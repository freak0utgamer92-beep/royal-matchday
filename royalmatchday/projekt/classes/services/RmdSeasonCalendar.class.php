<?php

final class RmdSeasonCalendar {
    public const MIGRATION='202612210003';
    private static ?WeakMap $cache=null;

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function forCycle(DbConnection $db,int $cycle): array {
        if ($cycle<1 || !self::ready($db)) return [];
        self::$cache??=new WeakMap();
        $entries=self::$cache[$db->connection]??[];
        if (!isset($entries[$cycle])) {
            $row=RmdSpotlightService::query($db,'SELECT slots FROM rmd_season_calendar WHERE cycle_id=?',[$cycle])[0]??[];
            $entries[$cycle]=json_decode($row['slots']??'[]',true,64,JSON_THROW_ON_ERROR);
            self::$cache[$db->connection]=$entries;
        }
        return $entries[$cycle];
    }

    public static function forSeason(DbConnection $db,int $season): array {
        if ($season<1 || !self::ready($db)) return [];
        $cycle=RmdSpotlightService::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0;
        return self::forCycle($db,(int)$cycle);
    }

    public static function store(DbConnection $db,int $cycle,array $plan): void {
        RmdSpotlightService::query($db,'INSERT INTO rmd_season_calendar(cycle_id,slots) VALUES (?,?)',
            [$cycle,json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        if (self::$cache!==null) unset(self::$cache[$db->connection]);
    }

    public static function kickoff(array $calendar,string $competition,string $round,int $earliest=0): int {
        $at=(int)($calendar['international'][$competition][$round]??0);
        if ($at && $at<$earliest) {
            throw new DomainException($competition.' · '.$round.' benötigt wegen der verspäteten Vorgängerrunde eine neue Terminplanung.');
        }
        return $at;
    }

    public static function leagueRows(DbConnection $db,array $schedule,bool $youth): array {
        $rows=$nations=[];
        foreach ($schedule['leagues'] as $id=>$league) {
            $teams=RmdSeasonExecution::leagueTeams($db,(int)$id);
            if ($issue=RmdSeasonExecution::leagueCapacityIssue($db,(int)$id,count($teams))) throw new DomainException($issue);
            foreach (RmdSeasonExecution::leagueDates($teams,$league['start'],$league['time'],
                $schedule['interval'],$schedule['winter_days'],$schedule['rounds']) as $day=>$matchday) {
                $rows[]=['calendar_key'=>'l'.$id,'competition'=>$league['name'],'nation'=>$league['nation'],
                    'area'=>$league['reserve']?'Reserve':'Profis','round'=>$day,'at'=>$matchday['kickoff'],'matches'=>count($matchday['pairs'])];
            }
            if (!$league['reserve']) $nations[$league['nation']][]=(int)$id;
        }
        if (!$youth) return $rows;
        $times=RmdCompetitionTimes::settings($db)['youth'];
        foreach ($nations as $nation=>$ids) {
            $plan=RmdYouthCompetitionPlan::plan($db,$nation,0,$schedule['start'],
                RmdYouthCompetitionPlan::seasonYouthLeagueScope($db,$nation,$ids));
            foreach ($plan['leagues']??[] as $league) {
                $id=(int)$league['id'];
                $teams=$plan['placed'][$id]??[];
                if (count($teams)<2) continue;
                $start=$schedule['youth'][$id]['start']??$schedule['start'];
                $time=$schedule['youth'][$id]['time']??$times[RmdCompetitionTimes::country($nation)][0]??null;
                foreach (RmdSeasonExecution::leagueDates($teams,$start,$time,$schedule['interval'],$schedule['winter_days'],2) as $day=>$matchday) {
                    $rows[]=['calendar_key'=>'y'.$id,'competition'=>$league['name'],'nation'=>$nation,
                        'area'=>'Jugend','round'=>$day,'at'=>$matchday['kickoff'],'matches'=>count($matchday['pairs'])];
                }
            }
        }
        return $rows;
    }

    public static function plan(DbConnection $db,array $schedule,array $leagueRows): array {
        $start=(int)$schedule['start'];
        $sequence=(int)$schedule['sequence'];
        $interval=(int)$schedule['interval'];
        $rest=max(1,(int)($schedule['rest_days']??SeasonSchedulerService::recommendedMinimumRestDays($interval)));
        $cupFirst=RmdCompetitionTimes::shift($start,$interval);
        $top=$nationalLast=[];
        $naturalEnd=$start;
        foreach ($leagueRows as $row) {
            $naturalEnd=max($naturalEnd,$row['at']);
            if ($row['area']!=='Profis') continue;
            $code=RmdCompetitionTimes::country($row['nation']);
            $nationalLast[$code]=max($nationalLast[$code]??0,$row['at']);
        }
        foreach ($schedule['leagues'] as $id=>$row) {
            $code=RmdCompetitionTimes::country($row['nation']);
            if (!$row['reserve'] && isset($nationalLast[$code])) $top[$code]??=(int)$id;
        }
        foreach (CompetitionCoreQualification::topLeagues(new CompetitionCenterData($db)) as $code=>$id) {
            if (isset($top[$code],$schedule['leagues'][$id])) $top[$code]=(int)$id;
        }
        ksort($top);
        $candidates=$finals=$cupEntrants=[];
        if ($schedule['national_cup']??true) foreach ($top as $code=>$id) {
            $definition=NationalCupService::calendarPreview($db,$id,array_keys($schedule['leagues']),
                ['cup_start_ts'=>$cupFirst,'cup_round_gap_days'=>1],[],0,[]);
            if (!$definition) continue;
            $cupEntrants[$definition['competition']]=array_fill_keys($definition['entrants'],true);
            $span=self::days($start,$nationalLast[$code]);
            $length=count($definition['rounds'])-1;
            $policyGap=(int)($schedule['cup_gap']??SeasonSchedulerService::recommendedCupRoundGapDays($interval));
            $gap=max(1,min($policyGap,intdiv(max(1,$span-$interval),max(1,$length))));
            foreach ($definition['rounds'] as $i=>$round) {
                $row=['competition'=>$definition['competition'],'nation'=>$definition['nation'],'area'=>'Profis',
                    'round'=>$round['name'],'matches'=>$round['matches'],'type'=>'cups',
                    'time'=>RmdCompetitionTimes::day($round['firstround_date'])->format('H:i'),
                    'offset'=>$interval+$i*$gap,'season'=>$sequence,'group'=>'national'];
                if ($round['finalround']) $finals[]=$row;
                else $candidates[]=$row;
            }
        }
        $internationalFrom=max(2,(int)getConfig('intcomp_start_season_seq',2));
        if (($schedule['international']??(($schedule['scope']??'full')==='full'))
            && $sequence>=$internationalFrom && getConfig('intcomp_enabled',1)) {
            $internationalSpan=$nationalLast?min($nationalLast):$naturalEnd;
            $gap=max($rest,min((int)($schedule['international_gap']??SeasonSchedulerService::recommendedInternationalIntervalDays($interval)),
                intdiv(max(1,self::days($start,$internationalSpan)-2*$interval),16)));
            foreach (RmdCompetitionTimes::settings($db)['international'] as $code=>[$time,,$from]) {
                if ($from===null || $sequence<(int)$from || ($code==='ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db))) continue;
                $name=array_search($code,FmtvMedia::international(),true)?:YouthInternationalCompetition::NAME;
                $row=['competition'=>$name,'nation'=>'International','area'=>$code==='yl'?'Jugend':'Profis',
                    'type'=>'international','time'=>$time,'season'=>$sequence,'group'=>'international','code'=>$code];
                if ($code==='sc') {
                    $candidates[]=$row+['round'=>'Supercup','matches'=>1,'offset'=>0];
                    continue;
                }
                $length=in_array($code,['ecl','yl'],true)?6:8;
                $slot=0;
                for ($i=1;$i<=$length;$i++, $slot++) {
                    $candidates[]=$row+['round'=>'Ligaphase Spieltag '.$i,'matches'=>18,'offset'=>2*$interval+$slot*$gap];
                }
                foreach (['Play-offs'=>8,'Achtelfinale'=>8,'Viertelfinale'=>4,'Halbfinale'=>2] as $round=>$games) {
                    $legs=$code==='yl'?['']:[' (Hin)',' (Rueck)'];
                    foreach ($legs as $leg) {
                        $candidates[]=$row+['round'=>$round.$leg,'matches'=>$games,'offset'=>2*$interval+$slot++*$gap];
                    }
                }
                $finals[]=$row+['round'=>'Finale','matches'=>1,'offset'=>0];
            }
        }
        usort($candidates,static fn($a,$b)=>[$a['offset'],$a['group'],$a['competition']]<=>[$b['offset'],$b['group'],$b['competition']]);
        $occupied=$prior=$slots=$events=$entrantsOnDay=[];
        foreach ($candidates as $row) {
            $name=$row['competition'];
            $minRest=$row['area']==='Jugend'?max(3,$rest):$rest;
            $day=max($row['offset'],isset($prior[$name])?$prior[$name]+$minRest:PHP_INT_MIN);
            for (;;$day++) {
                $available=true;
                for ($near=$day-$rest+1;$near<$day+$rest;$near++) {
                    if (!isset($occupied[$near])) continue;
                    if ($near===$day && $occupied[$near]===$row['group']
                        && !array_intersect_key($cupEntrants[$name]??[],$entrantsOnDay[$day]??[])) continue;
                    $available=false;
                    break;
                }
                if ($available) break;
            }
            $occupied[$day]=$row['group'];
            $entrantsOnDay[$day]=($entrantsOnDay[$day]??[])+($cupEntrants[$name]??[]);
            $prior[$name]=$day;
            $at=RmdCompetitionTimes::shift($start,$day,$row['time']);
            self::record($slots,$events,$row,$at);
        }
        $lastRound=$prior?max($prior):null;
        $lastByLeague=[];
        foreach ($leagueRows as $index=>$row) $lastByLeague[$row['calendar_key']]=$index;
        $previous=[];
        $end=$start;
        foreach ($leagueRows as $index=>&$row) {
            $key=$row['calendar_key'];
            $original=self::days($start,$row['at']);
            $day=isset($previous[$key])
                ?max($original,$previous[$key][0]+$original-$previous[$key][1]):$original;
            if ($lastRound!==null && $lastByLeague[$key]===$index) $day=max($day,$lastRound+$rest);
            $reason=$day>$original?'Saisonrhythmus nach reservierten Wettbewerbstagen':'';
            $movedForCompetition=false;
            for (;;) {
                if (isset($occupied[$day])) {
                    // Retain the two-day postponement, then check every later
                    // date so a recurring competition cannot hide all odd days.
                    $day+=$movedForCompetition?1:2;
                    $movedForCompetition=true;
                    $reason='Wettbewerbstag hat Vorrang · Zwei-Tage-Verlegung';
                    continue;
                }
                $near=false;
                for ($offset=1;$offset<$rest;$offset++) {
                    if (isset($occupied[$day-$offset]) || isset($occupied[$day+$offset])) { $near=true; break; }
                }
                if (!$near) break;
                $day++;
                if (!$reason) $reason='Regenerationszeit zu einem Wettbewerbstag';
            }
            $previous[$key]=[$day,$original];
            if ($day!==$original) {
                $row['original_at']=$row['at'];
                $row['reason']=$reason;
                $row['at']=RmdCompetitionTimes::shift($row['at'],$day-$original);
            }
            $slots['leagues'][$key][$row['round']]=$row['at'];
            $end=max($end,$row['at']);
        }
        unset($row);
        $finalDay=self::days($start,$end)+max($rest,$interval);
        $intlDay=$finalDay;
        foreach ($finals as $row) {
            $day=$finalDay;
            if ($row['type']==='cups') {
                $teams=$cupEntrants[$row['competition']];
                while (array_intersect_key($teams,$entrantsOnDay[$day]??[])) $day+=max($rest,$interval);
                $entrantsOnDay[$day]=($entrantsOnDay[$day]??[])+$teams;
                $intlDay=max($intlDay,$day);
            } else {
                $day=$intlDay+=max($rest,$interval);
            }
            $at=RmdCompetitionTimes::shift($start,$day,$row['time']);
            self::record($slots,$events,$row,$at);
            $end=max($end,$at);
        }
        $settings=FmtvService::settings($db);
        $background=array_fill_keys(array_map(static fn($league)=>'l'.$league['id'],
            RmdSpotlightService::query($db,"SELECT id FROM liga WHERE visibility_mode='background'")),true);
        $drawRows=[];
        usort($events,static fn($a,$b)=>$a['at']<=>$b['at']);
        $previous=[];
        foreach (array_keys($events) as $index) {
            $row=$events[$index];
            $name=$row['competition'];
            $prior=$previous[$name]??null;
            $previous[$name]=$index;
            if (($row['code']??'')==='yl' || ($row['code']??'')==='sc'
                || str_ends_with($row['round'],' (Rueck)')) continue;
            if ($row['type']==='international' && str_starts_with($row['round'],'Ligaphase') && $row['round']!=='Ligaphase Spieltag 1') continue;
            if (empty($settings['official'])) continue;
            $phase=str_starts_with($row['round'],'Ligaphase');
            $earliest=$prior===null?$start:$events[$prior]['at']+3*3600;
            $lead=max(24,(int)$settings['lead_hours'])*3600+(($phase?36:$row['matches'])*(int)$settings['spacing'])+30;
            $occupied=[];
            foreach ([...$leagueRows,...$events,...$drawRows] as $entry) {
                if (isset($background[$entry['calendar_key']??''])) continue;
                $occupied[RmdCompetitionTimes::day($entry['at'])->format('Y-m-d')]=true;
            }
            $drawAt=FmtvService::availableDrawStart($row['at']-$lead,$earliest,$occupied);
            if (!$drawAt) {
                // Insert a dedicated date into the common calendar. Shifting the
                // following dates together preserves existing gaps and pairings.
                $drawAt=RmdCompetitionTimes::shift($earliest,0,FmtvService::DRAW_TIME);
                if ($drawAt<$earliest || ($prior!==null && self::days($events[$prior]['at'],$drawAt)===0)) {
                    $drawAt=RmdCompetitionTimes::shift($drawAt,1);
                }
                $from=RmdCompetitionTimes::shift(min($drawAt,$row['at']),0,'00:00');
                $days=1;
                while (RmdCompetitionTimes::shift($row['at'],$days)-$lead<$drawAt
                    || RmdCompetitionTimes::shift($from,$days)<=$drawAt) $days++;
                $shift=static function(array &$entries)use($from,$days): void {
                    foreach ($entries as &$entry) {
                        if ($entry['at']<$from) continue;
                        if (isset($entry['calendar_key'])) {
                            $entry['original_at']??=$entry['at'];
                            $entry['reason']='Reservierter fmTV-Sendetag';
                        }
                        $entry['at']=RmdCompetitionTimes::shift($entry['at'],$days);
                    }
                    unset($entry);
                };
                $shift($leagueRows);
                $shift($events);
                $shift($drawRows);
            }
            $round=$phase?'Ligaphase':preg_replace('/ \(Hin\)$/D','',$row['round']);
            $draw=array_replace($row,['at'=>$drawAt,'draw_round'=>$round,'matches'=>null,'event'=>'fmTV-Auslosung · Vorschau']);
            $drawRows[]=$draw;
        }
        foreach ($leagueRows as $row) $slots['leagues'][$row['calendar_key']][$row['round']]=$row['at'];
        foreach ($events as $row) $slots[$row['type']][$row['competition']][$row['round']]=$row['at'];
        foreach ($drawRows as $row) $slots['draw'][$row['competition']][$row['draw_round']]=$row['at'];
        $end=max($start,...array_column([...$leagueRows,...$events],'at'));
        return $slots+['calendar'=>[...$leagueRows,...$events,...$drawRows],'end'=>$end];
    }

    private static function record(array &$slots,array &$events,array $row,int $at): void {
        $slots[$row['type']][$row['competition']][$row['round']]=$at;
        $events[]=$row+['at'=>$at,'event'=>'Anstoß · Vorschau'];
    }

    private static function days(int $start,int $end): int {
        return (int)RmdCompetitionTimes::day($start)->setTime(0,0)->diff(
            RmdCompetitionTimes::day($end)->setTime(0,0))->format('%r%a');
    }
}
