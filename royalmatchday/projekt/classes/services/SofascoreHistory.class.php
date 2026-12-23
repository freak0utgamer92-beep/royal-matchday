<?php

final class SofascoreHistory {
    // Club competitions verified in the source samples. Other calendars require a dated season.
    private const EUROPEAN_CLUB=[7,8,17,35,213,217,329,679,799,1129,2132,17015];
    private const LEVELS=[7=>0.96,8=>0.93,16=>0.95,17=>0.94,35=>0.91,213=>0.86,217=>0.76,258=>0.52,
        329=>0.78,357=>0.87,679=>0.86,799=>0.78,1129=>0.53,2132=>0.56,10783=>0.86,17015=>0.77];
    private const YOUTH=[258,1129,2132];
    private const LABELS=['laliga'=>8,'la liga'=>8,'bundesliga'=>35,'premier league'=>17,'dfb pokal'=>217,
        'dfb-pokal'=>217,'uefa champions league'=>7,'supercopa de españa'=>213,'copa del rey'=>329,
        'fifa club world cup'=>357,'fifa klub-wm'=>357,'uefa youth league'=>2132,'uefa europa league'=>679,
        'uefa conference league'=>17015,'uefa europa conference league'=>17015,
        'uefa nations league'=>10783,'fifa world cup'=>16,'u19 european championship'=>258,
        'club friendly games'=>853,'international friendly games'=>851];
    private const COUNTS=['goals','assists','yellow_cards','red_cards','xg','xa','saves','goals_conceded',
        'shots','accurate_passes','passes','tackles','interceptions','duels_won'];

    public static function isFriendly(array $record): bool {
        if (in_array((int)($record['competition_id']??0),[851,853],true) || !empty($record['friendly'])) return true;
        $label=(string)($record['competition']??'').' '.(string)($record['competition_slug']??'');
        return preg_match('/freundschaft|testspiel|\\bfriendl(?:y|ies)\\b|amistos[oa]s?|\\bamica(?:l|ux|les?)\\b/iu',$label)===1;
    }

    public static function usesClubCalendar(int $id): bool {
        return in_array($id,self::EUROPEAN_CLUB,true);
    }

    public static function competitionId(string $name): int {
        return self::LABELS[mb_strtolower(trim($name))]??0;
    }

    public static function competitionLabel(int $id): string {
        $label=array_search($id,self::LABELS,true);
        return $id===8?'LaLiga':($label===false?'Wettbewerb '.$id:mb_convert_case($label,MB_CASE_TITLE,'UTF-8'));
    }

    private static function fallbackPeriod(array $event): ?array {
        $at=$event['at'];
        $competition=(int)$event['competition_id'];
        // UEFA confirms league start on 24 September 2026 and the final on 13 June 2027.
        if ($competition===10783) {
            $start=gmmktime(0,0,0,9,24,2026);
            $end=gmmktime(23,59,59,6,13,2027);
            return $at>=$start && $at<=$end
                ? ['season_id'=>0,'start'=>$start,'end'=>$end,'name'=>'2026/27','youth'=>false]
                : null;
        }
        if ($competition===357 && $at>=gmmktime(0,0,0,6,15,2025) && $at<=gmmktime(23,59,59,7,13,2025)) {
            return ['season_id'=>0,'start'=>gmmktime(0,0,0,6,15,2025),'end'=>gmmktime(23,59,59,7,13,2025),'name'=>'2025','youth'=>false];
        }
        if ($competition===16 && $at>=gmmktime(0,0,0,6,11,2026) && $at<=gmmktime(23,59,59,7,19,2026)) {
            return ['season_id'=>0,'start'=>gmmktime(0,0,0,6,11,2026),'end'=>gmmktime(23,59,59,7,19,2026),'name'=>'2026','youth'=>false];
        }
        if (!self::usesClubCalendar($competition)) return null;
        $year=(int)gmdate('Y',$at)+((int)gmdate('n',$at)>=7?1:0);
        return ['season_id'=>0,'start'=>gmmktime(0,0,0,7,1,$year-1),'end'=>gmmktime(23,59,59,6,30,$year),
            'name'=>($year-1).'/'.$year,'youth'=>in_array($competition,self::YOUTH,true)];
    }

    public static function build(array $events,array $seasons,int $now): array {
        $segments=[];$unassigned=0;$friendly=0;$unknown=[];
        $competitiveEvents=[];$competitionTotals=[];$friendlySeasons=0;
        $priority=['complete'=>3,'partial'=>2,'unknown'=>1];
        $eligible=static fn(int $id): bool=>isset(self::LEVELS[$id]);
        $segmentKey=static fn(array $item,int $end): string=>$item['competition_id'].':'.gmdate('Y',$end).':'.$item['team_id'];
        foreach ($seasons as $season) {
            if (self::isFriendly($season)) {
                $friendlySeasons++;
                continue;
            }
            if (!$eligible((int)$season['competition_id'])) {
                $unknown[$season['competition_id']]=$season['competition']?:'Wettbewerb '.$season['competition_id'];
                $unassigned++;
                continue;
            }
            $key=$segmentKey($season,$season['end']);
            $season['youth']=!empty($season['youth']) || in_array((int)$season['competition_id'],self::YOUTH,true);
            $evidence=static fn(array $row): array=>[
                $priority[$row['coverage']]??0,$row['minutes'],
                count($row['statistics']??[]),($row['source']??'')==='JSON · Saisonstatistik',
            ];
            if (!isset($segments[$key]) || $evidence($season)>$evidence($segments[$key])) $segments[$key]=$season;
        }
        $eventGroups=[];$samples=[];
        $seen=[];
        foreach ($events as $event) {
            if ($event['at']>$now) continue;
            if (isset($event['event_id'])) {
                if (isset($seen[$event['event_id']])) continue;
                $seen[$event['event_id']]=true;
            }
            if (self::isFriendly($event)) {
                $friendly++;
                continue;
            }
            $competition=(int)$event['competition_id'];
            if (!$eligible($competition)) {
                $unassigned++;
                $unknown[$competition]=$event['competition']?:'Wettbewerb '.$competition;
                continue;
            }
            $competitiveEvents[]=$event;
            if (empty($event['appearance']) || empty($event['team_id']) || (empty($event['minutes']) && !isset($event['rating']))) continue;
            $period=$event['period']??null;
            foreach ($segments as $season) {
                if ($season['competition_id']===$event['competition_id'] && $season['team_id']===$event['team_id']
                    && $event['at']>=$season['start'] && $event['at']<=$season['end']) {
                    $period=$season;
                    break;
                }
            }
            $period??=self::fallbackPeriod($event);
            if (!$period) {
                $unassigned++;
                $unknown[$event['competition_id']]=$event['competition']?:'Wettbewerb '.$event['competition_id'];
                continue;
            }
            $key=$segmentKey($event,$period['end']);
            if (isset($event['rating'])) $samples[$key][]=$event['rating'];
            if (empty($event['appearance']) || empty($event['minutes']) || empty($event['team_id'])) continue;
            $eventGroups[$key]['period']=$period;
            $eventGroups[$key]['events'][]=$event;
        }
        foreach ($eventGroups as $key=>$group) {
            $period=$group['period'];
            $items=$group['events'];
            $first=$items[0];
            $aggregate=['competition_id'=>$first['competition_id'],'competition'=>$first['competition'],
                'team_id'=>$first['team_id'],'coverage'=>'events','appearances'=>count($items),'minutes'=>0,
                'rated_matches'=>0,'youth'=>!empty($period['youth']) || in_array((int)$first['competition_id'],self::YOUTH,true),
                'metrics'=>[],'source'=>'HTML · Spielübersicht'];
            $ratedMinutes=0;$weightedRating=0.0;
            $observations=[];
            foreach ($items as $event) {
                $aggregate['minutes']+=$event['minutes'];
                if (isset($event['rating'])) {
                    $ratedMinutes+=$event['minutes'];
                    $weightedRating+=$event['rating']*$event['minutes'];
                    $aggregate['rated_matches']++;
                }
                foreach (self::COUNTS as $field) {
                    if (isset($event[$field])) $observations[$field][]=$event[$field];
                }
            }
            if ($ratedMinutes) $aggregate['rating']=$weightedRating/$ratedMinutes;
            foreach ($observations as $field=>$values) {
                if (count($values)===count($items)) $aggregate[$field]=array_sum($values);
            }
            if (!isset($segments[$key]) || ($segments[$key]['coverage']!=='complete' && $aggregate['minutes']>$segments[$key]['minutes'])) {
                $segments[$key]=$aggregate+$period;
            }
        }
        $splits=[];$summary=[];
        foreach ($segments as $key=>$segment) {
            $closed=$segment['end']<$now;
            $year=(int)gmdate('Y',$segment['end']);
            $coverage=$segment['coverage'];
            $quality=match($coverage) {
                'complete'=>0.95,'partial'=>0.65,'events'=>0.38,default=>0.3
            };
            $ratings=$samples[$key]??[];
            if (count($ratings)>=5 && count($ratings)>=($segment['rated_matches']??$segment['appearances']??count($ratings))*0.6) {
                $mean=array_sum($ratings)/count($ratings);
                $deviation=sqrt(array_sum(array_map(static fn($rating)=>($rating-$mean)**2,$ratings))/count($ratings));
                $segment['rating_stddev']=round($deviation,3);
                $segment['rating_sample_size']=count($ratings);
                $quality*=1-min(0.12,max(0,$deviation-0.45)*0.10);
            }
            if (!isset($segment['rating']) && empty($segment['metrics'])) $quality*=0.65;
            $invalid=$segment['minutes']>10000 || ($segment['rated_matches']??0)>150
                || ($segment['appearances']??0)>300;
            $summary[]=$segment+['closed'=>$closed,'year'=>$year,'quality'=>$quality,'conflict'=>$invalid];
            if (!$invalid) {
                $competition=(int)$segment['competition_id'];
                $competitionTotals[$competition]??=['name'=>$segment['competition']?:'Wettbewerb '.$competition,'appearances'=>0,'minutes'=>0];
                $competitionTotals[$competition]['appearances']+=($segment['appearances']??0);
                $competitionTotals[$competition]['minutes']+=$segment['minutes'];
            }
            if (!$closed || $invalid || $year<(int)gmdate('Y',$now)-3 || $segment['minutes']<1
                || (!isset($segment['rating']) && empty($segment['metrics']))) continue;
            $splits[]=['season_end_year'=>$year,'competition'=>(string)$segment['competition_id'],
                'club'=>(string)$segment['team_id'],'segment'=>$key,'completed'=>true,'quality'=>$quality,'source'=>'sofascore']
                +array_intersect_key($segment,array_flip(['minutes','rated_matches','appearances','starts','rating','youth','metrics',
                    'goals','assists','yellow_cards','red_cards','xg','xa']));
        }
        usort($summary,static fn($a,$b)=>$b['end']<=>$a['end']);
        $policy=['competition_levels'=>self::LEVELS];
        if ($splits) $policy['latest_completed_year']=max(array_column($splits,'season_end_year'));
        return ['splits'=>$splits,'policy'=>$policy,'segments'=>$summary,'unassigned'=>$unassigned,
            'unassigned_competitions'=>array_values($unknown),'friendlies'=>$friendly,'friendly_seasons'=>$friendlySeasons,
            'competitive_events'=>$competitiveEvents,'competition_totals'=>$competitionTotals];
    }
}
