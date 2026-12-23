<?php

require_once __DIR__.'/MatchEventMetrics.class.php';

final class MatchTraceFacts {
    public static function coreEvents(array $events): array {
        $checks=['Dribbling'=>[], 'Elfmeter'=>[], 'Pfosten / Latte'=>[], 'VAR'=>[],
            'Torlinientechnik'=>[], 'Direktfreistoß-Tor'=>[], 'Glatt Rot / Gelb-Rot'=>[], 'Verletzung'=>[]];
        foreach ($events as $event) {
            $type=$event['event_type']??'';
            $outcome=$event['outcome']??'';
            $flags=$event['flags']??[];
            if ($type==='var_review' || !empty($flags['var_decision'])) $checks['VAR'][]=$event;
            if ($type==='goal_line_review' || !empty($flags['goal_line_decision'])) $checks['Torlinientechnik'][]=$event;
            if (in_array($type,['dribble_completed','dribble_failed'],true)) $checks['Dribbling'][]=$event;
            if ($type==='penalty' && empty($flags['penalty_shootout']) && MatchEventMetrics::isAttempt($event)) $checks['Elfmeter'][]=$event;
            if (MatchEventMetrics::isAttempt($event) && in_array($outcome,['woodwork','post_on_target','post_off_target'],true)) $checks['Pfosten / Latte'][]=$event;
            if (($type==='free_kick' || !empty($flags['direct_free_kick'])) && $outcome==='goal' && empty($flags['indirect'])) $checks['Direktfreistoß-Tor'][]=$event;
            if (in_array($type,['red_card','yellow_red_card','second_yellow_card'],true)) $checks['Glatt Rot / Gelb-Rot'][]=$event;
            if ($type==='injury') $checks['Verletzung'][]=$event;
        }
        return $checks;
    }

    public static function shots(array $events): array {
        $teams=$zones=$distances=[];
        foreach ($events as $event) {
            $flags=$event['flags']??[];
            if (!empty($flags['penalty_shootout'])) continue;
            $team=(int)($event['team_id']??0);
            $teams[$team]??=['attempts'=>0,'goals'=>0,'stopped'=>0];
            $type=$event['event_type']??'';
            $outcome=$event['outcome']??'';
            if ($type==='goal' || ($outcome==='goal' && in_array($type,['free_kick','penalty'],true))) $teams[$team]['goals']++;
            if (!MatchEventMetrics::isAttempt($event)) continue;
            $teams[$team]['attempts']++;
            if ($outcome==='saved') $teams[$team]['stopped']++;
            $zone=(string)($event['zone']??'') ?: 'unbekannt';
            $zones[$zone]=($zones[$zone]??0)+1;
            $band=MatchEventMetrics::shotDistanceBand($event);
            $distances[$band]=($distances[$band]??0)+1;
        }
        arsort($zones);
        $displayZones=[];
        foreach ($zones as $zone=>$count) $displayZones[MatchEventMetrics::SHOT_ZONES[$zone]??$zone]=$count;
        return ['teams'=>$teams,'zones'=>$displayZones,'distances'=>$distances];
    }
}
