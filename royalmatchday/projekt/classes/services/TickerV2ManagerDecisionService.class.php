<?php
/**
 * Adapter for an actual saved manager decision, under the controller's match lock.
 * Does not simulate, select a category or write matchreport. No fictitious players.
 */
final class TickerV2ManagerDecisionService {
    public static function change(array $before,array $after,array $positions=array()) {
        $fields=array();
        foreach($after as $field=>$value)
            if(array_key_exists($field,$before) && $before[$field]!==null && $value!==null
                && (string)$before[$field]!=='' && (string)$value!=='' && (string)$before[$field]!== (string)$value)
                $fields[]=$field;
        return array('before'=>$before,'after'=>$after,'changed_fields'=>$fields,'position_changes'=>$positions);
    }
    public static function publish(DbConnection $db,array $record,$teamId,array $change) {
        if(!$change['changed_fields'] && !$change['position_changes'])return array('visible'=>false,'reason'=>'no_actual_change');
        foreach(array('match_id','match_home_id','match_guest_id','match_home_name','match_guest_name','match_minutes','match_goals_home','match_goals_guest') as $field)
            if(!isset($record[$field]))throw new InvalidArgumentException('Missing actual match decision fact: '.$field);
        $home=new SimulationTeam((int)$record['match_home_id']);$away=new SimulationTeam((int)$record['match_guest_id']);
        $home->name=(string)$record['match_home_name'];$away->name=(string)$record['match_guest_name'];
        $home->setGoals((int)$record['match_goals_home']);$away->setGoals((int)$record['match_goals_guest']);
        if(!in_array((int)$teamId,array((int)$home->id,(int)$away->id),true))throw new InvalidArgumentException('Decision team is not in match');
        $match=new SimulationMatch((int)$record['match_id'],$home,$away,(int)$record['match_minutes']);
        $match->type=$record['match_spieltyp_raw']??$record['match_type']??'';
        $match->cupName=$record['match_cup_name']??'';$match->cupRoundName=$record['match_cup_round']??'';
        $match->cupRoundGroup=$record['match_cup_group']??'';$match->matchday=(int)($record['match_matchday']??0);
        // This is a decision-only projection, not a reconstructed physical match.
        // Its unspecified tactical/weather fields must never become narrative facts.
        StandardMatchEventLedgerService::attach($db,$match);
        $output=TickerV2Output::decision($db,$match,'tactical_change',(int)$teamId===(int)$home->id?$home:$away,
            array(),'changed',array('tactical_change'=>$change,'decision_only_projection'=>true,'source'=>'manager'));
        return $output;
    }
}

