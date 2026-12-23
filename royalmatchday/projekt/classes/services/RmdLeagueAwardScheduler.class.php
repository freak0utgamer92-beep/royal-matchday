<?php

require_once __DIR__.'/RmdHybridAwards.class.php';
require_once __DIR__.'/RmdAwardCeremony.class.php';

final class RmdLeagueAwardScheduler {
    public static function run(DbConnection $db,?int $cycleId=null): void {
        if (!RmdHybridAwards::ready($db) || !RmdAwardResults::ready($db)) return;
        $rules = RmdHybridAwards::settings($db);
        $traditional=$rules['enabled'] && $rules['auto_create'];
        if (!$traditional && (!class_exists('RmdAwardRatings') || !RmdAwardRatings::ready($db))) return;
        $now = time();
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $leagues = $traditional ? $query("SELECT C.id AS cycle_id,C.start_date,L.id AS league_id,L.name,L.land,
            MAX(M.datum) AS last_game,SUM(M.berechnet<>'1' OR M.berechnet IS NULL) AS pending
            FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id JOIN liga L ON L.id=S.liga_id AND L.is_reserve=0
            JOIN spiel M ON M.saison_id=S.id AND M.liga_id=L.id AND M.spieltyp='Ligaspiel'
            WHERE C.status='active' AND (?=0 OR C.id=?) GROUP BY C.id,C.start_date,L.id,L.name,L.land
            HAVING SUM(M.berechnet='1')>0",[$cycleId ?? 0,$cycleId ?? 0]) : [];
        $month = new DateTimeImmutable('first day of this month 00:00:00');
        $monthEnd = $month->getTimestamp();
        $monthStart = $month->modify('-1 month')->getTimestamp();
        foreach ($leagues as $league) {
            $start = (int)$league['start_date'];
            $last = (int)$league['last_game'];
            if ($start < $monthEnd && $last >= $monthStart) {
                foreach (['coach_month','transfer_month'] as $category) {
                    self::plan($db,$league,$category,max($start,$monthStart),$monthEnd,$rules);
                }
            }
            if (!(int)$league['pending'] && $last <= $now) {
                foreach (['coach_season','transfer_season'] as $category) {
                    if ($category==='coach_season' && RmdAwardRatings::forLeague(
                        RmdAwardRatings::policy($db,(int)$league['cycle_id'],RmdAwardCeremony::config($db)),(int)$league['league_id'])) continue;
                    self::plan($db,$league,$category,$start,$last+1,$rules);
                }
            }
        }
        $args = [$cycleId ?? 0,$cycleId ?? 0];
        $planned = $query("SELECT P.*,L.name,L.land FROM rmd_award_schedule P JOIN liga L ON L.id=P.league_id
            WHERE P.status IN ('planned','review') AND (?=0 OR P.cycle_id=?) ORDER BY P.deadline,P.league_id,P.category",$args);
        foreach ($planned as $slot) {
            $ballot=['id'=>$slot['ballot_id'],'category'=>$slot['category']];
            if ($traditional || RmdRatedLeagueVoting::owns($db,$ballot)) self::organize($db,$slot,$rules,$now);
        }
    }

    private static function plan(DbConnection $db,array $league,string $category,int $from,int $until,array $rules): void {
        // A rescheduled last fixture can move the period before a draft is opened. Reuse an existing season slot.
        $period = str_ends_with($category,'_season') ? 0 : $until;
        RmdCommunityAwards::query($db,'INSERT IGNORE INTO rmd_award_schedule
            (cycle_id,league_id,period_end,category,period_start,deadline,stats_until) VALUES (?,?,?,?,?,?,?)',
            [(int)$league['cycle_id'],(int)$league['league_id'],$period,$category,$from,time()+3600*$rules['review_hours'],$until]);
    }

    private static function organize(DbConnection $db,array $slot,array $rules,int $now): void {
        $key = [(int)$slot['cycle_id'],(int)$slot['league_id'],(int)$slot['period_end'],$slot['category']];
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        RmdCommunityAwards::transaction($db,static function () use ($db,$slot,$rules,$now,$key,$query) {
            $where = ' WHERE cycle_id=? AND league_id=? AND period_end=? AND category=?';
            $current = $query('SELECT * FROM rmd_award_schedule'.$where.' FOR UPDATE',$key)[0];
            if (!in_array($current['status'],['planned','review'],true)) return;
            $official = $query("SELECT A.user_id FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
                WHERE (A.league_id=? OR (A.league_id=0 AND A.country=?
                    AND A.team_role='league_director')) AND A.team_role IN ('league_editor','league_director')
                AND A.starts_at<=? AND A.revoked_at=0 AND (A.ends_at=0 OR A.ends_at>?)
                ORDER BY (A.team_role='league_editor') DESC,A.is_substitute,A.id LIMIT 1",[$key[1],$slot['land'],$now,$now]);
            $responsible = (int)($official[0]['user_id'] ?? 0);
            $deadline = (int)$current['deadline'];
            $takeOver = (!$responsible && $rules['auto_missing']) || ($now >= $deadline && $rules['auto_deadline']);
            $rated=RmdRatedLeagueVoting::owns($db,['id'=>$current['ballot_id'],'category'=>$slot['category']]);
            if (!$responsible && !$takeOver && !$rated) return;

            $id = (int)$current['ballot_id'];
            if (!$id) {
                $existing = $query("SELECT A.id FROM rmd_award_ballot A
                    WHERE A.season_id=? AND A.league_id=? AND A.category=? AND A.audience='league'
                    AND (?=0 OR (A.starts_at>=? AND A.starts_at<?)) AND NOT EXISTS (SELECT 1 FROM rmd_award_schedule S WHERE S.ballot_id=A.id)
                    ORDER BY A.released DESC,A.starts_at,A.id LIMIT 1",
                    [$key[0],$key[1],$key[3],$key[2],(int)$slot['stats_until'],(int)$slot['stats_until']+28*86400])[0] ?? null;
                if ($existing) {
                    $id = (int)$existing['id'];
                } else {
                    $title = RmdCommunityAwards::CATEGORIES[$key[3]];
                    $starts = max($now,$deadline);
                    $ends = $starts+3600*$rules['vote_hours'];
                    if ($takeOver) {
                        $starts = $now;
                        $ends = $starts+3600*$rules['vote_hours'];
                    }
                    $query("INSERT INTO rmd_award_ballot (title,description,category,season_id,league_id,country,audience,
                        starts_at,ends_at,publish_at,created_by,created_at) VALUES (?,?,?,?,?,?,'league',?,?,?,0,?)",
                        [$title,'Liga-Award · Nominierung anhand gespielter Ligaspiele und bestätigter Transfers.',
                            $key[3],$key[0],$key[1],$slot['land'],$starts,$ends,$ends,$now]);
                    $id = (int)$db->connection->insert_id;
                }
                $query("UPDATE rmd_award_schedule SET ballot_id=?,responsible_id=?,status='review'".$where,[$id,$responsible,...$key]);
            } elseif ($responsible !== (int)$current['responsible_id']) {
                $query('UPDATE rmd_award_schedule SET responsible_id=?'.$where,[$responsible,...$key]);
            }
            $ballot = RmdCommunityAwards::ballot($db,$id,true);
            if ($ballot['released']) {
                $query("UPDATE rmd_award_schedule SET status='released'".$where,$key);
                return;
            }
            if (!$rated) {
                RmdCommunityAwards::suggestNominees($db,$ballot,(int)$slot['period_start'],(int)$slot['stats_until'],6);
            } elseif (!$responsible || $now >= $deadline) {
                $takeOver=true;
            }
            if (!$takeOver) return;
            self::release($db,$ballot,$rules,(int)$slot['period_start'],(int)$slot['stats_until'],$now);
        });
    }

    public static function release(DbConnection $db,array $ballot,array $rules,int $from,int $until,int $now): void {
        $id = (int)$ballot['id'];
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $starts = max($now,(int)$ballot['starts_at']);
        $ends = max((int)$ballot['ends_at'],$starts+3600*$rules['vote_hours']);
        $publish = max($ends,(int)$ballot['publish_at']);
        if (RmdRatedLeagueVoting::owns($db,$ballot)) {
            RmdRatedLeagueVoting::freeze($db,$ballot,$rules);
        } else {
            RmdHybridAwards::freeze($db,$ballot,$rules,$from,$until);
        }
        $query('UPDATE rmd_award_ballot SET starts_at=?,ends_at=?,publish_at=?,released=1 WHERE id=?',[$starts,$ends,$publish,$id]);
        $query("UPDATE rmd_award_schedule SET status='released' WHERE ballot_id=?",[$id]);
    }

    public static function window(DbConnection $db,array $ballot): array {
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $slot = $query('SELECT period_start,stats_until FROM rmd_award_schedule WHERE ballot_id=?',[(int)$ballot['id']])[0] ?? null;
        if ($slot) return [(int)$slot['period_start'],(int)$slot['stats_until']];
        $cycle = $query('SELECT start_date,planned_end_date FROM season_cycle WHERE id=?',[(int)$ballot['season_id']])[0];
        $until = min(time(),(int)$ballot['starts_at'],(int)$cycle['planned_end_date'] ?: PHP_INT_MAX);
        $from = (int)$cycle['start_date'];
        if (str_ends_with($ballot['category'],'_month')) {
            $month = (new DateTimeImmutable('@'.($until-1)))->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $from = max($from,$month->modify('first day of this month')->setTime(0,0)->getTimestamp());
        }
        return [$from,max($from+1,$until)];
    }
}
