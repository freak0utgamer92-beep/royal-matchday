<?php

require_once __DIR__.'/RmdCommunityAwards.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';
require_once __DIR__.'/RmdAwardResults.class.php';
require_once __DIR__.'/SeasonSchedulerService.class.php';

final class RmdSeasonCloseChecks {
    public static function monitor(DbConnection $db): void {
        $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
        if (!$query("SHOW TABLES LIKE 'rmd_season_preparation'",[])) return;
        $cycles = $query("SELECT id,name FROM season_cycle WHERE status='active' ORDER BY id",[]);
        foreach ($cycles as $cycle) {
            $id = (int)$cycle['id'];
            $checks = self::forCycle($db,$id);
            $open = array_filter($checks['leagues'],static fn($league)=>$league['beendet']!=='1');
            $unplayed = array_sum(array_column($open,'pending'));
            $missing = count(array_filter($open,static fn($league)=>(int)$league['fixtures']===0));
            $cases = count($checks['cases']);
            $awards = count($checks['awards']);
            $ready = $open && !$unplayed && !$missing && !$cases && !$awards && !$checks['competitions'];
            $details = json_encode(['open'=>count($open),'matches'=>$unplayed,'missing'=>$missing,'cases'=>$cases,'awards'=>$awards,'competitions'=>$checks['competitions']],JSON_THROW_ON_ERROR);
            RmdCommunityAwards::transaction($db,static function() use ($db,$query,$id,$cycle,$details,$ready) {
                $query('INSERT IGNORE INTO rmd_season_preparation (cycle_id) VALUES (?)',[$id]);
                $prior = $query('SELECT notified_ready FROM rmd_season_preparation WHERE cycle_id=? FOR UPDATE',[$id])[0];
                if ($ready && !$prior['notified_ready']) {
                    $members = $query('SELECT U.id FROM user U WHERE '.RmdIngameAdmin::condition($db, 'U'), []);
                    foreach ($members as $member) RmdOfficialNotice::send($db,(int)$member['id'],'bell',
                        'Saisonabschluss prüfen',$cycle['name'].' ist nach der automatischen Vorprüfung bereit.',
                        'home');
                }
                $query('UPDATE rmd_season_preparation SET checked_at=?,notified_ready=?,details=? WHERE cycle_id=?',
                    [time(),(int)$ready,$details,$id]);
            });
        }
    }

    public static function assertLeagueCanClose(DbConnection $db,array $season): void {
        $id = (int)$season['id'];
        $activeCups = SeasonSchedulerService::activeCupFixtureFilter($db);
        $pending = (int)RmdCommunityAwards::query($db,"SELECT COUNT(*) AS n FROM spiel WHERE saison_id=?
            AND spieltyp IN ('Ligaspiel','Pokalspiel') AND berechnet='0' $activeCups",[$id])[0]['n'];
        if ($pending) throw new DomainException($pending.' Pflichtspiele dieser Liga-Saison sind noch offen.');
        if (RmdCompetitionRewards::outstanding($db,$id)) throw new DomainException('Für diese Saison sind noch Spielprämien zu buchen.');
        if (RmdYouthCompetitionPlan::ready($db) && RmdSpotlightService::query($db,"SELECT 1 FROM youthmatch M
            JOIN youth_league Y ON Y.id=M.youth_league_id
            WHERE M.youth_saison_id=? AND Y.rmd_code IS NOT NULL AND M.simulated='0' LIMIT 1",[$id])) {
            throw new DomainException('Nationale Jugendligaspiele dieser Saison sind noch offen.');
        }
        require_once __DIR__.'/YouthInternationalCompetition.class.php';
        if (YouthInternationalCompetition::mustFinish($db,$id)) {
            throw new DomainException('Das Finale der UEFA Youth League dieser Saison steht aus.');
        }
        if (YouthInternationalCompetition::installed($db)) {
            $query = static fn($sql,$args)=>RmdCommunityAwards::query($db,$sql,$args);
            if ($query("SELECT id FROM competition_season WHERE season_id=? AND core_prize_rules IS NOT NULL AND status<>'completed' LIMIT 1",[$id])) {
                throw new DomainException('Der nationale Pokal dieser Saison ist noch nicht abgeschlossen.');
            }
            $cashPending=DatabaseMigrationService::isMigrationApplied($db,'202612110001')
                && $query('SELECT season_id FROM competition_youth_grant WHERE season_id=? AND cash_booked=0 LIMIT 1',[$id]);
            if ($cashPending || $query('SELECT season_id FROM competition_youth_budget WHERE season_id=? AND settled_at=0',[$id])
                || $query("SELECT M.id FROM spiel M JOIN competition_season C ON C.season_id=M.saison_id AND C.cup_name=M.pokalname
                    WHERE M.saison_id=? AND C.core_prize_rules IS NOT NULL AND M.spieltyp='Pokalspiel' AND M.berechnet='1'
                    AND M.national_cup_prizes_settled=0 LIMIT 1",[$id])) {
                throw new DomainException('Für den Saisonabschluss stehen noch Wettbewerbsprämien zur Buchung aus.');
            }
        }
        $cycle = (int)($season['season_cycle_id']??0);
        if (!$cycle) return;
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        if ($query("SHOW TABLES LIKE 'sport_court_case'") && $query("SELECT C.id FROM sport_court_case C
            JOIN season_cycle G ON G.id=? WHERE C.league_id=? AND C.is_valid=1
            AND C.status IN ('eingegangen','in_pruefung','stellungnahme')
            AND (G.start_date=0 OR C.incident_ts=0 OR C.incident_ts>=G.start_date) LIMIT 1",[$cycle,(int)$season['liga_id']])) {
            throw new DomainException('Für diese Liga ist noch ein Sportgerichtsverfahren offen.');
        }
        require_once __DIR__.'/RmdAwardCeremony.class.php';
        if (!RmdAwardCeremony::enabled($db,$cycle) && self::openAwards($db,$cycle,(int)$season['liga_id'])) {
            throw new DomainException('Das Ergebnis eines Saison-Awards dieser Liga steht noch aus.');
        }
    }

    public static function lock(DbConnection $db): string {
        if (RmdTestSeasonRun::blocksRegularWork($db)) {
            throw new DomainException('Der Saisonprobelauf steuert den Saisonwechsel dieser Testwelt.');
        }
        $schema = (string)RmdCommunityAwards::query($db,'SELECT DATABASE() AS db')[0]['db'];
        $name = 'rmd-season-close-'.substr(hash('sha256',$schema),0,32);
        $row = RmdCommunityAwards::query($db,'SELECT GET_LOCK(?,0) AS acquired',[$name])[0];
        if ((int)$row['acquired']!==1) throw new DomainException('Ein Saisonabschluss läuft bereits.');
        return $name;
    }

    public static function unlock(DbConnection $db,string $name): void {
        RmdCommunityAwards::query($db,'SELECT RELEASE_LOCK(?)',[$name]);
    }

    public static function forCycle(DbConnection $db, int $cycleId): array {
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $activeCups = SeasonSchedulerService::activeCupFixtureFilter($db,'M.');
        $leagues = $query("SELECT S.id,S.beendet,L.name,
            SUM(CASE WHEN M.id IS NOT NULL AND M.berechnet='0' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN M.spieltyp='Ligaspiel' THEN 1 ELSE 0 END) AS fixtures
            FROM saison S JOIN liga L ON L.id=S.liga_id
            LEFT JOIN spiel M ON M.saison_id=S.id AND M.spieltyp IN ('Ligaspiel','Pokalspiel') $activeCups
            WHERE S.season_cycle_id=? GROUP BY S.id,S.beendet,L.name ORDER BY L.name,S.id",[$cycleId]);
        $cases = [];
        if ($query("SHOW TABLES LIKE 'sport_court_case'")) {
            $cases = $query("SELECT C.id,C.subject,L.name FROM sport_court_case C
                JOIN liga L ON L.id=C.league_id JOIN season_cycle G ON G.id=?
                WHERE C.is_valid=1 AND C.status IN ('eingegangen','in_pruefung','stellungnahme')
                AND (G.start_date=0 OR C.incident_ts=0 OR C.incident_ts>=G.start_date)
                AND EXISTS (SELECT 1 FROM saison S WHERE S.season_cycle_id=G.id AND S.liga_id=L.id)
                ORDER BY C.id",[$cycleId]);
        }
        require_once __DIR__.'/YouthInternationalCompetition.class.php';
        $competitions=[];
        if (RmdTestSeasonRun::usesOfficialDraws() && FmtvService::ready($db)) {
            foreach ($query("SELECT F.competition,F.round_name FROM fmtv_show F JOIN saison S ON S.id=F.season_id
                WHERE S.season_cycle_id=? AND F.mode='official' AND F.competition<>'UEFA Youth League'
                AND F.status IN ('scheduled','live') ORDER BY F.scheduled_at,F.id",[$cycleId]) as $draw) {
                $competitions[]=$draw['competition'].' · '.$draw['round_name'].' · fmTV-Auslosung steht aus';
            }
        }
        foreach ($leagues as $league) {
            if (RmdCompetitionRewards::outstanding($db,(int)$league['id'])) $competitions[]=$league['name'].' · Spielprämien ausstehend';
        }
        if (RmdYouthCompetitionPlan::ready($db)) {
            foreach ($query("SELECT Y.land,Y.name,COUNT(*) n FROM youthmatch M
                JOIN youth_league Y ON Y.id=M.youth_league_id JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND Y.rmd_code IS NOT NULL AND M.simulated='0'
                GROUP BY Y.id,Y.land,Y.name ORDER BY Y.land,Y.name",[$cycleId]) as $youth) {
                $competitions[]=$youth['land'].' · '.$youth['name'].' · '.$youth['n'].' offene Spiele';
            }
        }
        if (YouthInternationalCompetition::installed($db)) {
            foreach ($leagues as $league) {
                if (YouthInternationalCompetition::mustFinish($db,(int)$league['id'])) $competitions[]='UEFA Youth League · Finale ausstehend';
            }
            foreach ($query("SELECT C.cup_name FROM competition_season C JOIN saison S ON S.id=C.season_id
                WHERE S.season_cycle_id=? AND C.core_prize_rules IS NOT NULL AND C.status<>'completed'",[$cycleId]) as $cup) {
                $competitions[]=$cup['cup_name'].' · Abschluss ausstehend';
            }
        }
        return ['leagues'=>$leagues,'cases'=>$cases,'awards'=>self::openAwards($db,$cycleId),'competitions'=>$competitions];
    }

    public static function openAwards(DbConnection $db,int $cycle,int $league=0): array {
        if (!RmdCommunityAwards::ready($db)) return [];
        $closed = RmdAwardResults::ready($db);
        $join = $closed ? 'LEFT JOIN rmd_award_closed X ON X.ballot_id=A.id' : '';
        $pending = $closed ? 'X.ballot_id IS NULL' : 'A.publish_at>'.time();
        $policy = RmdHybridAwards::ready($db) ? RmdHybridAwards::settings($db) : null;
        $review = ($policy['enabled'] ?? 0) && $policy['auto_create'] ? "
            OR (A.released=0 AND EXISTS (SELECT 1 FROM rmd_award_schedule P WHERE P.ballot_id=A.id AND P.status='review'))" : '';
        return RmdCommunityAwards::query($db,"SELECT A.id,A.title,A.publish_at,A.released FROM rmd_award_ballot A $join
            WHERE A.season_id=? AND (?=0 OR A.league_id=?) AND A.category IN ('coach_season','transfer_season')
            AND ((A.released=1 AND $pending) $review) ORDER BY A.publish_at,A.id",[$cycle,$league,$league]);
    }
}
