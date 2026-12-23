<?php
/** Immutable narrative envelope. Missing physical transitions remain explicit gaps. */
final class NarrativeScene {
    public static function build(array $scene,array $events,array $gaps=array()) {
        $first=$events?reset($events):array();$last=$events?end($events):array();$roles=array();$phases=array('origin'=>array(),'build_up'=>array(),'development'=>array(),'climax'=>array(),'resolution'=>array());
        foreach($events as $e) {
            foreach($e['roles']??array() as $role=>$p)if(!empty($p['id']))$roles[$role][(int)$p['id']]=$p;
            $t=$e['event_type'];$phase=in_array($t,array('duel_ball_won','throw_in','match_boundary'),true)?'origin':
                (in_array($t,array('pass_completed','long_pass_completed','possession','build_up','attack_aborted'),true)?'build_up':
                (in_array($t,array('sprint_duel','one_vs_one','dribble_completed','pressing','ball_carry'),true)?'development':
                (in_array($t,array('shot','goal','penalty'),true)?'climax':'resolution')));
            $phases[$phase][]=(int)$e['event_id'];
        }
        $types=array_column($events,'event_type');$goal=in_array('goal',$types,true);
        return array('version'=>1,'scene_id'=>$scene['event_id'],'attack_id'=>$scene['event_chain_id']??0,
            'start_time'=>array('minute'=>$first['minute']??$scene['minute'],'event_id'=>$first['event_id']??0,'seconds'=>null),
            'end_time'=>array('minute'=>$last['minute']??$scene['minute'],'event_id'=>$last['event_id']??0,'seconds'=>null),
            'team_id'=>$scene['acting_team_id'],'possession_team_id'=>$scene['possession_team_id']??null,
            'event_ids'=>array_column($events,'event_id'),'participants'=>$roles,'start_zone'=>$first['zone']??null,'end_zone'=>$last['zone']??null,
            'action_types'=>$types,'outcome'=>$last['outcome']??null,'importance'=>$scene['importance']??0,
            'evidence_refs'=>array_column($events,'event_id'),'score_before'=>$first['match_snapshot']['score_before']??$scene['score_before']??null,
            'score_after'=>$scene['score'],'phases'=>$phases,'data_gaps'=>array_values(array_unique($gaps)),
            'detail_level'=>$goal?'major':(count($events)>=3?'developed':'short'),'events'=>$events);
    }
}
