<?php
/** One definition for an actual attempt, shared by analyses and editorial totals. */
final class MatchEventMetrics {
    public const SHOT_ZONES=['DL'=>'Abwehr links','DM'=>'Abwehr zentral','DR'=>'Abwehr rechts',
        'ML'=>'Mittelfeld links','MM'=>'Mittelfeld zentral','MR'=>'Mittelfeld rechts',
        'AL'=>'Angriff links','AM'=>'Angriff zentral','AR'=>'Angriff rechts'];

    public static function shotDistanceBand(array $event): string {
        $distance=(int)($event['flags']['shot_distance_m']??0);
        return match (true) {
            $distance<=0=>'Ohne Distanzangabe', $distance<=16=>'Bis 16 m',
            $distance<=25=>'17–25 m', $distance<=34=>'26–34 m', default=>'Ab 35 m',
        };
    }
    /** Equal model-time intervals, not the number of text/decision records in a tick. */
    public static function possessionTicks(array $events) {
        $ticks=array();
        foreach($events as $e) {
            $f=$e['flags']??array();$tick=(int)($f['physical_action_ordinal']??0);
            if(($f['physical_model']??'')!=='discrete_pitch_v1' || $tick<1 || !empty($f['penalty_shootout']) || !empty($f['ticker_v2_observation']))continue;
            if(!array_key_exists('possession_team_id',$e['ball_state']??array()))continue;
            $id=(int)($e['event_id']??0);
            if(!isset($ticks[$tick]) || $ticks[$tick]['id']<$id)$ticks[$tick]=array('id'=>$id,'team'=>(int)$e['ball_state']['possession_team_id']);
        }
        $counts=array();foreach($ticks as $tick)if($tick['team']>0)$counts[$tick['team']]=($counts[$tick['team']]??0)+1;
        return $counts;
    }
    public static function isCornerOccurrence(array $e) {
        if(($e['event_type']??'')!=='corner')return false;
        return ($e['flags']['physical_model']??'')!=='discrete_pitch_v1' || ($e['outcome']??'')==='goal_delivery';
    }
    /** One currently valid disciplinary decision per incident, including visible provisional decisions. */
    public static function cardCounts(array $events) {
        $states=array();$fallback=0;
        foreach($events as $e) {
            $type=$e['event_type']??'';$f=$e['flags']??array();$incident=$f['decision_incident']??array();
            $eventId=(int)($e['event_id']??0);$rank=$eventId>0?$eventId:++$fallback;
            $group=$incident['incident_id']??('card:'.$eventId.':'.$fallback);
            if(in_array($type,array('yellow_card','second_yellow_card','red_card'),true)) {
                if(isset($states[$group]) && $states[$group]['rank']>$rank)continue;
                $states[$group]=array('rank'=>$rank,'team_id'=>(int)($e['team_id']??0),'type'=>$type);continue;
            }
            if($type!=='var_review' || empty($f['rescinded_card_event_id']))continue;
            if(empty($incident['incident_id']))$group='card:'.(int)$f['rescinded_card_event_id'].':0';
            if(isset($states[$group]) && $states[$group]['rank']>$rank)continue;
            $review=$f['review']??$incident['review']??array();
            $final=$review['final_decision']['card']??null;
            $variant=array('yellow'=>'yellow_card','second_yellow'=>'second_yellow_card','red'=>'red_card')[$final]??null;
            $teamId=(int)($incident['offender_team_id']??$e['roles']['offender']['team_id']??$states[$group]['team_id']??0);
            $states[$group]=array('rank'=>$rank,'team_id'=>$teamId,'type'=>$variant);
        }
        $counts=array();foreach($states as $state) {
            if(!$state['type'] || !$state['team_id'])continue;$team=$state['team_id'];
            if(!isset($counts[$team]))$counts[$team]=array('cards'=>0,'yellow_cards'=>0,'red_cards'=>0);
            $counts[$team]['cards']++;
            if($state['type']!=='red_card')$counts[$team]['yellow_cards']++;
            if($state['type']!=='yellow_card')$counts[$team]['red_cards']++;
        }
        return $counts;
    }
    public static function isCompletedPass(array $e) {
        $type = $e['event_type'] ?? '';
        return in_array($type, array('pass_completed', 'long_pass_completed'), true)
            || ($type === 'corner' && ($e['outcome'] ?? '') === 'goal_delivery')
            || ($type === 'free_kick' && ($e['outcome'] ?? '') === 'short_pass');
    }
    public static function isOnTarget(array $e) {
        return self::isAttempt($e) && in_array($e['outcome'] ?? '',
            array('goal', 'saved', 'goal_line_clearance', 'goal_line_pending'), true);
    }
    public static function isFailedPass(array $e) {
        $type = $e['event_type'] ?? '';
        if (in_array($type, array('pass_intercepted', 'pass_failed'), true)) return true;
        if ($type === 'offside' && !empty($e['flags']['failed_pass'])) return true;
        if ($type === 'defensive_action' && ($e['outcome'] ?? '') === 'pass_deflected') return true;
        // A defender's clearance to touch is not a second failed pass.
        return $type === 'pass_out' && empty($e['flags']['defensive_clearance']);
    }
    public static function passTeamId(array $e) {
        return (int) ($e['roles']['passer']['team_id'] ?? $e['team_id'] ?? 0);
    }
    public static function isAttempt(array $e) {
        if(!empty($e['flags']['penalty_shootout']) || ($e['flags']['counts_as_new_shot']??true)===false)return false;
        $type=$e['event_type'];$out=$e['outcome']??'';
        if(in_array($type,array('shot','goal'),true))return true;
        return in_array($type,array('free_kick','penalty'),true)
            && in_array($out,array('goal','saved','wide','over','off_target','blocked','woodwork','post_on_target','post_off_target'),true);
    }
}
