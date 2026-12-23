<?php

require_once __DIR__.'/RmdSpotlightService.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';
require_once __DIR__.'/RmdCommunityAwards.class.php';

final class RmdTeamCenter {
    public const ROLES = [
        'league_director'=>['Ligadirektor','Betreute Ligen und redaktionelle Aufgaben koordinieren.'],
        'league_editor'=>['Ligaleiter','Spieltag und Saison für die zugewiesene Liga redaktionell begleiten.'],
        'transfer_committee'=>['Transferkomitee','Zugewiesene Transferprüfungen bearbeiten.'],
        'sport_court'=>['Sportgericht','Zugewiesene Verfahren bearbeiten.'],
        'import_helper'=>['Import-Helfer','Zugewiesene Vereins- und Kaderimporte vorbereiten.'],
    ];

    public static function ready(DbConnection $db): bool {
        return count(RmdSpotlightService::query($db, "SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('rmd_team_assignment','rmd_team_task','rmd_team_audit')")) === 3;
    }

    public static function active(DbConnection $db, int $userId, int $now): array {
        return RmdSpotlightService::query($db, "SELECT A.*, L.name AS league FROM rmd_team_assignment A
            INNER JOIN user U ON U.id=A.user_id AND U.status='1' LEFT JOIN liga L ON L.id=A.league_id
            WHERE A.user_id=? AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            ORDER BY A.team_role,A.id", [$userId,$now,$now]);
    }

    public static function leagues(DbConnection $db, array $assignment): array {
        if (!in_array($assignment['team_role'], ['league_director','league_editor'], true)) return [];
        return RmdSpotlightService::query($db, "SELECT L.id,L.name,L.land, (
                SELECT MIN(M.datum) FROM spiel M WHERE M.liga_id=L.id AND M.spieltyp='Ligaspiel'
                AND M.berechnet='0' AND M.datum>=?
            ) AS next_match FROM liga L WHERE L.is_reserve=0 AND (?=0 OR L.id=?) AND (?='' OR L.land=?)
            ORDER BY L.land,L.name", [
            time(),(int)$assignment['league_id'],(int)$assignment['league_id'],$assignment['country'],$assignment['country'],
        ]);
    }

    public static function matchday(DbConnection $db,int $league): array {
        if ($league<1) return [];
        $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
        $next = $query("SELECT M.saison_id,M.spieltag FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE M.liga_id=? AND M.spieltyp='Ligaspiel' AND M.berechnet='0' AND M.datum>=? AND S.beendet='0'
            ORDER BY M.datum,M.id LIMIT 1",[$league,time()])[0] ?? null;
        if (!$next) return [];
        $fixtures = $query("SELECT M.id,M.datum,M.spieltag,H.name AS home,G.name AS away,
            COALESCE(H.sa_punkte,0) AS home_points,COALESCE(G.sa_punkte,0) AS away_points,
            (SELECT COUNT(*) FROM verein C WHERE C.liga_id=M.liga_id AND C.status='1' AND C.sa_punkte>H.sa_punkte) + 1 AS home_rank,
            (SELECT COUNT(*) FROM verein C WHERE C.liga_id=M.liga_id AND C.status='1' AND C.sa_punkte>G.sa_punkte) + 1 AS away_rank
            FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            WHERE M.saison_id=? AND M.liga_id=? AND M.spieltag=? AND M.spieltyp='Ligaspiel' AND M.berechnet='0'
            ORDER BY M.datum,M.id",[(int)$next['saison_id'],$league,(int)$next['spieltag']]);
        foreach ($fixtures as &$match) {
            $match['interest'] = 100 - min(100, 4*((int)$match['home_rank']+(int)$match['away_rank']-2)
                + min(35,abs((int)$match['home_points']-(int)$match['away_points'])*2));
        }
        unset($match);
        usort($fixtures,static fn($a,$b)=>[$b['interest'],-$b['datum'],-$b['id']]<=>[$a['interest'],-$a['datum'],-$a['id']]);
        return $fixtures;
    }

    public static function completeTask(DbConnection $db, int $userId, int $taskId): bool {
        $now = time();
        $affected = 0;
        if (RmdMatchdayTask::ready($db) && RmdSpotlightService::query($db,'SELECT id FROM competition_auto_news_log WHERE task_id=?',[$taskId])) return false;
        $review = RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_import_review'")
            ? ' AND NOT EXISTS (SELECT 1 FROM rmd_import_review R WHERE R.task_id=T.id)' : '';
        RmdSpotlightService::query($db, "UPDATE rmd_team_task T INNER JOIN rmd_team_assignment A ON A.id=T.assignment_id
            INNER JOIN user U ON U.id=A.user_id AND U.status='1' SET T.completed_at=?
            WHERE T.id=? AND A.user_id=? AND T.completed_at=0 AND A.revoked_at=0 AND A.starts_at<=?
            AND (A.ends_at=0 OR A.ends_at>?)".$review, [$now,$taskId,$userId,$now,$now], $affected);
        return $affected === 1;
    }

    public static function audit(DbConnection $db, int $userId, int $actor, string $event, array $details): void {
        RmdSpotlightService::query($db, 'INSERT INTO rmd_team_audit (user_id,actor_id,event,details,created_at) VALUES (?,?,?,?,?)', [
            $userId,$actor,$event,json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),time(),
        ]);
    }

    public static function awardDrafts(DbConnection $db,int $userId): array {
        if (!RmdCommunityAwards::ready($db)) return [];
        $scheduled = RmdHybridAwards::ready($db);
        $join = $scheduled ? 'LEFT JOIN rmd_award_schedule P ON P.ballot_id=B.id' : '';
        $deadline = $scheduled ? ',P.deadline' : '';
        $now = time();
        $drafts = RmdCommunityAwards::query($db,"SELECT B.id,B.title,B.category,L.name AS league,B.starts_at $deadline
            FROM rmd_award_ballot B JOIN liga L ON L.id=B.league_id $join
            WHERE B.released=0 AND B.starts_at>? AND EXISTS (
                SELECT 1 FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
                WHERE A.user_id=? AND (A.team_role='league_editor' AND A.league_id=B.league_id
                    ".($scheduled ? "OR A.team_role='league_director' AND P.responsible_id=A.user_id" : "").")
                AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            ) ORDER BY B.starts_at,B.id LIMIT 30",[$now,$userId,$now,$now]);
        foreach ($drafts as &$draft) {
            if (empty($draft['deadline'])) continue;
            $draft['nominees'] = RmdCommunityAwards::query($db,'SELECT name_snapshot,details_snapshot,reason
                FROM rmd_award_candidate WHERE ballot_id=? ORDER BY id',[(int)$draft['id']]);
            foreach ($draft['nominees'] as &$candidate) $candidate['display_name'] = RmdCommunityAwards::displayName($draft,$candidate);
            unset($candidate);
        }
        return $drafts;
    }

    public static function ceremonyScope(): string {
        return "A.team_role='league_director' AND A.user_id=? AND A.revoked_at=0 AND A.starts_at<=?
            AND (A.ends_at=0 OR A.ends_at>?) AND (A.league_id>0 OR A.country<>'')
            AND (A.league_id=0 OR A.league_id=L.id) AND (A.country='' OR A.country=L.land)";
    }

    public static function ceremonies(DbConnection $db,int $userId,int $now): array {
        require_once __DIR__.'/RmdAwardCeremony.class.php';
        if (!RmdAwardCeremony::ready($db) || !FmtvService::ready($db)) return [];
        $scope=self::ceremonyScope();
        return RmdCommunityAwards::query($db,"SELECT C.id,C.title,C.scheduled_at,L.name AS league,
            EXISTS(SELECT 1 FROM rmd_team_audit H WHERE H.event='gala_confirmed' AND
                CAST(JSON_UNQUOTE(JSON_EXTRACT(H.details,'$.ceremony')) AS UNSIGNED)=C.id AND
                CAST(JSON_UNQUOTE(JSON_EXTRACT(H.details,'$.scheduled_at')) AS UNSIGNED)=C.scheduled_at) AS confirmed
            FROM rmd_ceremony C JOIN fmtv_show F ON F.id=C.show_id AND F.status='scheduled'
            JOIN liga L ON L.id=C.league_id AND L.is_reserve=0
            WHERE C.scope='league' AND C.scheduled_at>? AND EXISTS (
                SELECT 1 FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1' WHERE $scope
            ) ORDER BY C.scheduled_at,C.id",[$now,$userId,$now,$now]);
    }

    private static function awardOrganizer(DbConnection $db,array $ballot,int $userId,int $now): bool {
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $league = (int)$ballot['league_id'];
        $assignments = $query("SELECT A.user_id,A.team_role FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
            JOIN liga L ON L.id=? WHERE A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            AND ((A.team_role='league_editor' AND A.league_id=L.id) OR (A.team_role='league_director'
                AND (A.league_id=L.id OR (A.league_id=0 AND A.country=L.land))))
            ORDER BY (A.team_role='league_editor') DESC,A.is_substitute,A.id FOR SHARE",[$league,$now,$now]);
        $role = $assignments[0]['team_role'] ?? null;
        foreach ($assignments as $assignment) {
            if ($assignment['team_role'] === $role && (int)$assignment['user_id'] === $userId) return true;
        }
        return false;
    }

    public static function approveAward(DbConnection $db,int $userId,int $id): void {
        require_once __DIR__.'/RmdLeagueAwardScheduler.class.php';
        if (!RmdHybridAwards::ready($db)) throw new DomainException('Die Liga-Automatik ist nicht verfügbar.');
        RmdCommunityAwards::transaction($db,static function() use ($db,$userId,$id) {
            $slot = RmdCommunityAwards::query($db,"SELECT * FROM rmd_award_schedule WHERE ballot_id=? AND status='review' FOR UPDATE",[$id])[0] ?? null;
            $ballot = RmdCommunityAwards::ballot($db,$id,true);
            $now = time();
            if (!$slot || !$ballot || $ballot['released'] || $now >= (int)$slot['deadline']
                || !self::awardOrganizer($db,$ballot,$userId,$now)) {
                throw new DomainException('Dieser Entwurf kann von dir nicht freigegeben werden.');
            }
            $rules = RmdHybridAwards::settings($db);
            if (!$rules['enabled'] && !RmdRatedLeagueVoting::owns($db,$ballot)) {
                throw new DomainException('Die Liga-Automatik ist deaktiviert.');
            }
            RmdLeagueAwardScheduler::release($db,$ballot,$rules,(int)$slot['period_start'],(int)$slot['stats_until'],$now);
            self::audit($db,$userId,$userId,'award_approved',['award'=>$id]);
        });
    }

    public static function nominateAward(DbConnection $db,int $userId,int $ballotId,int $subjectId,int $clubId,string $reason): void {
        $reason = trim($reason);
        if ($reason==='' || mb_strlen($reason)>450 || !self::ready($db) || !RmdCommunityAwards::ready($db)) {
            throw new DomainException('Bitte eine Nominierungsbegründung mit höchstens 450 Zeichen angeben.');
        }
        RmdCommunityAwards::transaction($db,static function() use ($db,$userId,$ballotId,$subjectId,$clubId,$reason) {
            $ballot = RmdCommunityAwards::ballot($db,$ballotId,true);
            $now = time();
            if (!$ballot || $ballot['released'] || !$ballot['league_id'] || $ballot['starts_at']<=$now
                || !self::awardOrganizer($db,$ballot,$userId,$now)) {
                throw new DomainException('Dieser Award-Entwurf liegt außerhalb deiner Zuständigkeit oder wurde bereits freigegeben.');
            }
            $candidate = RmdCommunityAwards::nominee($db,$ballot,$subjectId,$clubId);
            if (!$candidate || !$candidate['name'] || RmdCommunityAwards::ownCandidate([
                'owner_id'=>$candidate['owner'],'other_owner_id'=>$candidate['other_owner'],
            ],$userId)) throw new DomainException('Der Datensatz passt nicht zum Award oder betrifft deine eigene Kandidatur.');
            if (RmdCommunityAwards::query($db,'SELECT id FROM rmd_award_candidate WHERE ballot_id=? AND subject_id=?',[$ballotId,$subjectId])) {
                throw new DomainException('Dieser Datensatz wurde bereits nominiert.');
            }
            RmdCommunityAwards::storeNominee($db,$ballotId,$subjectId,$candidate,$reason);
            self::audit($db,$userId,$userId,'award_nomination',['award'=>$ballotId,'subject'=>$subjectId]);
        });
    }

    public static function remindOverdue(DbConnection $db): void {
        if (!self::ready($db)) return;
        $now = time();
        $tasks = RmdSpotlightService::query($db, "SELECT T.id,T.title,A.user_id FROM rmd_team_task T
            JOIN rmd_team_assignment A ON A.id=T.assignment_id JOIN user U ON U.id=A.user_id AND U.status='1'
            WHERE T.completed_at=0 AND T.overdue_notice_at=0 AND T.due_at>0 AND T.due_at<?
            AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            ORDER BY T.due_at,T.id LIMIT 40", [$now,$now,$now]);
        foreach ($tasks as $task) {
            RmdCommunityAwards::transaction($db, static function() use ($db,$now,$task) {
                $changed = 0;
                RmdSpotlightService::query($db,"UPDATE rmd_team_task T JOIN rmd_team_assignment A ON A.id=T.assignment_id
                    JOIN user U ON U.id=A.user_id AND U.status='1' SET T.overdue_notice_at=?
                    WHERE T.id=? AND T.completed_at=0 AND T.overdue_notice_at=0 AND T.due_at>0 AND T.due_at<?
                    AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)",
                    [$now,(int)$task['id'],$now,$now,$now],$changed);
                if ($changed === 1) {
                    RmdOfficialNotice::send($db,(int)$task['user_id'],'both','TeamCenter-Aufgabe überfällig',$task['title'],'team-center');
                }
            });
        }
    }
}
