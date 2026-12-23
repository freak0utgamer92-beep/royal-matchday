<?php

require_once __DIR__.'/SeasonSchedulerService.class.php';

final class RmdSuccessorCompetitions {
    public static function run(WebSoccer $website,DbConnection $db,array $plan,array $options,int $successor,?float $deadline=null): bool {
        $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
        $cycle=(int)$plan['cycle_id'];
        $start=(int)$plan['successor_start'];
        $interval=(int)$plan['interval_days'];
        $cupAt=SeasonSchedulerService::parseHmOrDefault(getConfig('national_cup_kickoff_time','20:00'),'20:00');
        $clAt=SeasonSchedulerService::parseHmOrDefault(getConfig('intcomp_cl_kickoff_time','21:00'),'21:00');
        $elAt=SeasonSchedulerService::parseHmOrDefault(getConfig('intcomp_el_kickoff_time','18:45'),'18:45');
        $finalAt=SeasonSchedulerService::parseHmOrDefault(getConfig('national_cup_final_kickoff_time','20:45'),'20:45');
        $rhythm=RmdCompetitionTimes::rhythm($db,$cycle);
        $cadence=SeasonSchedulerService::buildCompetitionCadence($start,$interval,$cupAt,$clAt,$finalAt,
            (int)($rhythm['cup_gap']??0),(int)($rhythm['international_gap']??0));
        $kickoffs=RmdCompetitionTimes::ready($db)?RmdCompetitionTimes::international($db):['cl'=>$clAt,'el'=>$elAt,'ecl'=>$elAt];
        $times=RmdCompetitionTimes::settings($db);
        $testSchedule=RmdTestSeasonRun::scheduleForCycle($db,$cycle);
        $leagues=$query("SELECT L.*,S.id,S.liga_id FROM saison S JOIN liga L ON L.id=S.liga_id
            WHERE S.season_cycle_id=? AND L.is_reserve=0 ORDER BY S.id",[$successor]);
        $countries=[];
        foreach ($leagues as $league) {
            $nation=RmdTestSquadService::leagueNation($league);
            $countries[RmdCompetitionTimes::country($nation)] ??= array_replace($league,['land'=>$nation]);
        }
        if ($options['national_cup']) {
            require_once __DIR__.'/NationalCupService.class.php';
            if (DatabaseMigrationService::isMigrationApplied($db,'202612100006')) {
                $configured = (new CompetitionCenterData($db))->templates()['national_cup'] ?? [];
                $seasonByLeague = array_column($leagues,null,'liga_id');
                foreach (CompetitionCoreQualification::NATIONS as $code=>$name) {
                    $nation = $configured[$code] ?? [];
                    $entry = $seasonByLeague[(int)($nation['rules']['leagues'][1]??0)] ?? null;
                    if (!$entry) continue;
                    $nation=RmdTestSquadService::leagueNation($entry);
                    $countries[RmdCompetitionTimes::country($nation)]=array_replace($entry,['land'=>$nation]);
                }
            }
            $leagueScope=array_map('intval',array_column($leagues,'liga_id'));
            foreach ($countries as $league) {
                self::step($db,$cycle,'national_cup',(int)$league['id'],static function() use ($website,$db,$league,$plan,$start,$cadence,$leagueScope) {
                    $result=NationalCupService::applySeasonStartByLeague($website,$db,(int)$league['id'],$plan['successor_name'],
                        (int)$league['liga_id'],$start,['first_cup_ts'=>$cadence['cup_start_ts'],'round_gap_days'=>$cadence['cup_round_gap_days'],
                            'round_kickoff_times'=>RmdCompetitionTimes::ready($db)?'':(string)getConfig('national_cup_round_kickoff_times',''),
                            'league_scope'=>$leagueScope]);
                    if (!in_array($result['status'],['created','complete'],true)) {
                        throw new DomainException('Der nationale Pokal für '.$league['land'].' konnte nicht vorbereitet werden ('.(int)$result['total_teams'].' berechtigte Vereine).');
                    }
                });
                if ($deadline!==null && microtime(true)>=$deadline) return false;
            }
        }
        if ($options['youth']) {
            require_once __DIR__.'/YouthLeagueDataService.class.php';
            if (YouthLeagueDataService::isEnabled()) {
                YouthLeagueDataService::ensureSchema($db);
                foreach ($countries as $league) {
                    $country=$league['land'];
                    $season=(int)$league['id'];
                    $youthTime=$times['youth'][RmdCompetitionTimes::country($country)][0]??null;
                    $managed=RmdYouthCompetitionPlan::leagues($db,$country);
                    $scope=RmdYouthCompetitionPlan::seasonYouthLeagueScope($db,$country);
                    $placement=$managed?RmdYouthCompetitionPlan::assign($db,$country,$season,$start,$scope,$website):[];
                    foreach (($managed?:$query('SELECT id FROM youth_league WHERE land=? ORDER BY sort_order,id',[$country])) as $youth) {
                        $youthId=(int)$youth['id'];
                        $season=(int)($placement['leagueSeasons'][$youthId]??$league['id']);
                        $stage=$cycle===$successor?'initial_youth':'youth';
                        self::step($db,$cycle,$stage,$youthId,static function() use ($db,$youthId,$season,$start,$interval,$options,$youthTime,$testSchedule) {
                            TrainingCenterService::atomic($db,static function() use ($db,$youthId,$season,$start,$interval,$options,$youthTime,$testSchedule) {
                                YouthLeagueDataService::autoAssignLeagueTeamsIfEmpty($db,$youthId,$season);
                                if (count(YouthLeagueDataService::getLeagueTeamIds($db,$youthId,$season))<2
                                    || YouthLeagueDataService::countLeagueMatches($db,$youthId,$season)>0) return;
                                $individual=$testSchedule['youth'][$youthId]??[];
                                $date=RmdCompetitionTimes::day($start)->modify('+'.max(0,(int)($individual['date_offset']??0)).' days')->format('Y-m-d');
                                $resolved=RmdCompetitionTimes::resolveStart($date,$youthTime,'',$individual['time_override']??'','Jugendliga #'.$youthId);
                                YouthLeagueDataService::generateLeagueSchedule($db,$youthId,$season,
                                    $resolved['start'],$interval,
                                    (int)$options['winter_break_days'],2,false,$resolved['time']);
                            });
                        });
                        if ($deadline!==null && microtime(true)>=$deadline) return false;
                    }
                }
            }
        }
        $international=$options['international'] && (!RmdCompetitionTimes::ready($db)
            || RmdCompetitionTimes::sequence($plan['successor_name'],1)>=max(2,(int)getConfig('intcomp_start_season_seq',2)));
        if ($international && $leagues) {
            self::prepareInternational($website,$db,$cycle,$successor,(int)$leagues[0]['id'],$start,$cadence,$kickoffs);
        }
        if ($deadline!==null && microtime(true)>=$deadline) return false;
        foreach ($leagues as $league) {
            $season=(int)$league['id'];
            self::step($db,$cycle,'alignment',$season,static function() use ($db,$query,$league,$season,$options,$plan,$finalAt,$interval,$kickoffs,$international) {
                if (!$options['national_cup'] && !$international) return;
                $end=(int)$query("SELECT MAX(datum) AS latest FROM spiel WHERE saison_id=? AND spieltyp='Ligaspiel'",[$season])[0]['latest'];
                $cup=$options['national_cup'] ? NationalCupService::getCupNameForLeagueSeason($db,(int)$league['liga_id'],$plan['successor_name']) : '';
                SeasonSchedulerService::alignFinalSequence($db,$end,$season,$cup,$finalAt[0],$finalAt[1],$interval,$kickoffs);
                if ($international) SeasonSchedulerService::shiftInternationalMatchesForLeagueBusyDays($db,$season);
            });
            if (getConfig('messages_enabled') && class_exists('MessagesDataService')) {
                MessagesDataService::ensureBriefeVereinIdColumn($db);
                RmdCommunityAwards::transaction($db,static function() use ($db,$cycle,$season,$league) {
                    self::step($db,$cycle,'league_inbox',$season,static function() use ($db,$season,$league) {
                        SeasonSchedulerService::emitLeagueScheduleInboxMessages($db,$season,(int)$league['liga_id']);
                    });
                });
            }
            if ($deadline!==null && microtime(true)>=$deadline) return false;
        }
        if (RmdCompetitionTimes::ready($db)) {
            RmdCompetitionTimes::storeRhythm($db,$successor,$cadence['cup_round_gap_days'],$cadence['international_interval_days']);
            RmdCompetitionTimes::updateCycleEnd($db,$successor);
        }
        return true;
    }

    public static function prepareInternational(WebSoccer $website,DbConnection $db,int $cycle,int $successor,int $season,int $start,array $cadence,array $kickoffs): void {
        $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        require_once __DIR__.'/InternationalCompetitionService.class.php';
        InternationalCompetitionService::ensureSchema($db);
        $qualificationCycle=$cycle!==$successor?$cycle:(int)($query("SELECT id FROM season_cycle WHERE id<? AND status='completed' ORDER BY id DESC LIMIT 1",[$successor])[0]['id']??0);
        RmdCommunityAwards::transaction($db,static function() use ($db,$cycle,$season,$query,$qualificationCycle) {
            if ($query("SELECT 1 FROM rmd_season_competition_step WHERE cycle_id=? AND stage='international' AND reference_id=?",[$cycle,$season])) return;
            self::step($db,$cycle,'qualification_fixed',$season,static function() use ($db,$season,$qualificationCycle) {
                InternationalCompetitionService::seedSuccessorQualification($db,$qualificationCycle,$season);
            });
        });
        require_once __DIR__.'/YouthInternationalCompetition.class.php';
        self::step($db,$cycle,'international_youth',$season,static function() use ($db,$season,$cadence) {
            YouthInternationalCompetition::ensureRoster($db,$season);
            InternationalCompetitionService::reserveYouthSeasonBudget($db,$season);
            YouthInternationalCompetition::start($db,$season,RmdCompetitionTimes::shift($cadence['international_start_ts'],1),
                $cadence['international_interval_days']);
        });
        self::step($db,$cycle,'international',$season,static function() use ($website,$db,$season,$start,$cadence,$kickoffs) {
            InternationalCompetitionService::generateForSeason($website,$db,$season,array_merge(InternationalCompetitionService::getSchedulerOptions(),[
                'rmd_planning'=>true,
                'start_ts'=>$cadence['international_start_ts'],'competition_kickoff_times'=>$kickoffs,
                'matchday_interval_days'=>$cadence['international_interval_days'],
                'supercup_start_ts'=>max($cadence['supercup_start_ts'],min($start,RmdTestSeasonCenter::seasonTimestamp($db)+3600)),
            ]));
        });
    }

    private static function step(DbConnection $db,int $cycle,string $stage,int $reference,callable $work): void {
        if (RmdSpotlightService::query($db,'SELECT completed_at FROM rmd_season_competition_step
            WHERE cycle_id=? AND stage=? AND reference_id=?',[$cycle,$stage,$reference])) return;
        $work();
        RmdSpotlightService::query($db,'INSERT INTO rmd_season_competition_step
            (cycle_id,stage,reference_id,completed_at) VALUES (?,?,?,?)',[$cycle,$stage,$reference,time()]);
    }
}
