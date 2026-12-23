<?php
/** Independent role/team invariants, not a comparison of an envelope to itself. */
final class TickerV2RoleValidator {
    public static function failures(array $scene) {
        $type=$scene['event_type'];$own=$scene['acting_team_id'];$opponent=$scene['opponent_team_id'];
        $rules=array();
        if(in_array($type,array('shot','goal','penalty'),true)) {
            $rules=array('shooter'=>$own,'creator'=>$own,'assist'=>$own,'defender'=>$opponent,'goalkeeper'=>$opponent);
            if($type==='penalty')$rules=array_merge($rules,array('offender'=>$opponent,'fouled'=>$own));
            if($type==='goal')$rules['scorer']=($scene['flags']['goal_flavor']??'')==='own_goal'?$opponent:$own;
        } elseif(in_array($type,array('pass_completed','long_pass_completed','pass_intercepted'),true)) {
            $rules=array('passer'=>$own,'receiver'=>$own,'interceptor'=>$opponent);
        } elseif($type==='duel_ball_won') {
            $rules=array('winner'=>$own,'loser'=>$opponent);
        } elseif(in_array($type,array('corner','free_kick'),true)) {
            $rules=array('passer'=>$own,'receiver'=>$own,'target'=>$own,'shooter'=>$own,'goalkeeper'=>$opponent,'defender'=>$opponent);
        } elseif($type==='foul') {
            $rules=array('actor'=>$own,'offender'=>$own,'fouled'=>$opponent);
        } elseif($type==='substitution') {
            $rules=array('sub_in'=>$own,'sub_out'=>$own);
        } elseif($type==='substitution_preparation') {
            foreach(array_keys($scene['roles']) as $role)if(preg_match('/^sub_(?:in|out)_\d+$/',$role))$rules[$role]=$own;
        } elseif(in_array($type,array('yellow_card','red_card','second_yellow_card','injury','treatment'),true)) {
            $rules=array('actor'=>$own);
        }
        $failures=array();
        foreach($rules as $role=>$team) {
            $player=$scene['roles'][$role]??array();
            if(!empty($player['id']) && (int)($player['team_id']??0)!==(int)$team)$failures[]=$role.':wrong_team';
        }
        if($type==='foul') {
            $offender=$scene['roles']['offender']['id']??$scene['roles']['actor']['id']??null;
            $fouled=$scene['roles']['fouled']['id']??null;
            if($offender && $fouled && $offender===$fouled)$failures[]='foul:self_foul';
        }
        return $failures;
    }
}
