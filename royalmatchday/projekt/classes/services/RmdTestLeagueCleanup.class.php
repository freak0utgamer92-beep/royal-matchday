<?php

final class RmdTestLeagueCleanup {
    public const MIGRATION='202612210002';

    public static function apply(DbConnection $db,bool $confirmed=false): array {
        $released=RmdTestSeasonCenter::legacyTestWorldAuthorized($db);
        if (!$released && !$confirmed) return ['removed'=>0,'blocked'=>[]];

        $result=['removed'=>0,'blocked'=>[]];
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$released,$confirmed,&$result): void {
            $q=static fn(string $sql,array $args=[])=>RmdSpotlightService::query($db,$sql,$args);
            $run=RmdTestSeasonRun::current($db);
            if ($q("SELECT id FROM season_cycle WHERE status IN ('setup','active','running','planned') LIMIT 1")
                || ($run && !in_array($run['state'],['completed','cancelled'],true))) {
                $result['blocked'][]='Die Bereinigung benötigt eine Testwelt ohne offene Saison oder laufenden Probelauf.';
                return;
            }
            if (!DatabaseMigrationService::isMigrationApplied($db,'202612110010') || !RmdYouthCompetitionPlan::integrityReady($db)) {
                $result['blocked'][]='Die Migrationen für den Testwelt-Generator und die Jugendzuordnung fehlen.';
                return;
            }
            if (!RmdTestSquadService::acquireClubNameLock($db)) {
                $result['blocked'][]='Der Testwelt-Generator verarbeitet gerade einen Auftrag. Bitte die Bereinigung erneut ausführen.';
                return;
            }
            try {
            $result=TrainingCenterService::atomic($db,static function()use($db,$released,$confirmed,$q): array {
                $removed=0;
                $blocked=[];
                $cancelled=[];
                // A confirmed roster correction supersedes queued generator plans
                // based on the old roster sizes. The generator lock excludes active writes.
                if ($confirmed) {
                    $openJobs=$q("SELECT id FROM rmd_testworld_run
                        WHERE state IN ('queued','failed','planning','plan_failed','review') ORDER BY id FOR UPDATE");
                    foreach ($openJobs as $job) {
                        $id=(int)$job['id'];
                        $q("UPDATE rmd_testworld_run SET state='cancelled',updated_at=?,error_text=?
                            WHERE id=?",[time(),'Generatorauftrag vor der bestätigten Testligen-Bereinigung beendet. Bereits gespeicherte Daten bleiben erhalten.',$id]);
                        $cancelled[]=$id;
                    }
                }
                $pending=$q("SELECT id FROM rmd_testworld_run WHERE state='queued' ORDER BY id");
                if ($pending) {
                    $blocked[]='Bitte zuerst offene Testwelt-Generatoraufträge abschließen: #'.implode(', #',array_column($pending,'id')).'.';
                    return compact('removed','blocked','cancelled');
                }
                $targets=[];
                foreach ($q("SELECT * FROM liga WHERE COALESCE(is_reserve,0)=0
                    AND visibility_mode IN ('active','background') ORDER BY id FOR UPDATE") as $league) {
                    $profile=CompetitionCoreConfiguration::startLeague($league);
                    if (!$profile) continue;
                    $target=(int)$profile['clubs'];
                    if (!in_array($profile['country'],['EN','ES'],true)) {
                        $target=min($target,CompetitionCoreConfiguration::leagueSize($league)??$target);
                    }
                    $id=(int)$league['id'];
                    // The explicitly confirmed correction also covers imported clubs
                    // in the two historically overfilled divisions.
                    $allowImported=$released || (in_array($profile['country'],['EN','ES'],true) && $profile['tier']===2);
                    if ($q("SELECT M.id FROM saison S JOIN spiel M ON M.saison_id=S.id
                        WHERE S.liga_id=? AND S.beendet='0' AND M.spieltyp='Ligaspiel' LIMIT 1",[$id])) {
                        $blocked[]=$league['name'].' · Eine offene Liga-Saison hat bereits einen Spielplan.';
                        continue;
                    }
                    $q('UPDATE liga SET target_clubs=? WHERE id=? AND NOT (target_clubs <=> ?)',[$target,$id,$target]);
                    $targets[$profile['country']][$profile['tier']]=$target;
                    $clubs=$q("SELECT V.id,V.name,V.user_id,O.entity_id generated,
                        EXISTS(SELECT 1 FROM verein R WHERE R.parent_club_id=V.id AND R.status='1' AND R.team_type IN ('reserve','u23')) reserve_attached
                        FROM verein V LEFT JOIN rmd_testworld_origin O ON O.kind='club' AND O.entity_id=V.id
                        WHERE V.liga_id=? AND V.status='1' AND COALESCE(V.nationalteam,'0')='0'
                        AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.team_type,'first')='first'
                        ORDER BY (O.entity_id IS NOT NULL) DESC,V.id DESC FOR UPDATE",[$id]);
                    $extra=max(0,count(RmdSeasonExecution::leagueTeams($db,$id))-$target);
                    $eligible=array_values(array_filter($clubs,static fn($club)=>
                        empty($club['user_id']) && empty($club['reserve_attached']) && ($allowImported || !empty($club['generated']))));
                    foreach (array_slice($eligible,0,$extra) as $club) {
                        $clubId=(int)$club['id'];
                        $q("UPDATE verein SET liga_id=NULL,status='0' WHERE id=? AND liga_id=?",[$clubId,$id]);
                        $q('DELETE FROM rmd_youth_assignment_pending WHERE verein_id=?',[$clubId]);
                        $removed++;
                    }
                    if ($extra>count($eligible)) {
                        $remaining=$extra-count($eligible);
                        $protected=array_values(array_filter($clubs,static fn($club)=>!empty($club['user_id']) || !empty($club['reserve_attached'])));
                        $blocked[]=$league['name'].' · '.$remaining.' überzählige Vereine verbleiben. Geschützte Vereine: '
                            .(implode(', ',array_column($protected,'name'))?:'Keine. Für die übrigen Vereine fehlt eine nachgewiesene Testherkunft.');
                    }
                }
                $youthCodes=['U19-PL','U19-CH','U19-DH','U19-LN'];
                foreach (RmdYouthCompetitionPlan::profiles() as $profile) {
                    if (!in_array($profile['code'],$youthCodes,true)) continue;
                    $country=RmdCompetitionTimes::country($profile['land']);
                    $capacity=$targets[$country][$profile['level']]??$profile['capacity'];
                    $q('UPDATE youth_league SET rmd_capacity=? WHERE rmd_code=?',[$capacity,$profile['code']]);
                    $q("UPDATE youth_tabelle_markierung M JOIN youth_league L ON L.id=M.youth_league_id
                        SET M.platz_von=?,M.platz_bis=? WHERE L.rmd_code=? AND M.bezeichnung='Abstieg'",
                        [$capacity-$profile['down']+1,$capacity,$profile['code']]);
                }
                foreach (['England','Spanien'] as $nation) {
                    RmdYouthCompetitionPlan::lockNation($db,$nation);
                    $plan=RmdYouthCompetitionPlan::plan($db,$nation,0,(int)getNowAsTimestamp(),[],true,true);
                    if (empty($plan['initial'])) continue;
                    foreach ($plan['placed'] as $division=>$members) foreach ($members as $clubId) {
                        $q('INSERT INTO rmd_youth_assignment_pending (verein_id,youth_league_id) VALUES (?,?)
                            ON DUPLICATE KEY UPDATE youth_league_id=VALUES(youth_league_id)',[$clubId,$division]);
                    }
                    foreach ($plan['waiting'] as $clubId) {
                        $q('UPDATE rmd_youth_assignment_pending SET youth_league_id=NULL WHERE verein_id=?',[$clubId]);
                    }
                }
                return compact('removed','blocked','cancelled');
            });
            } finally {
                RmdTestSquadService::releaseClubNameLock($db);
            }
        });
        return $result;
    }
}
