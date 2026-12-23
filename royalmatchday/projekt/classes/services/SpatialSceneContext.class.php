<?php
/** Stage A: observations of actual action participants, NEVER formation-derived coordinates. */
final class SpatialSceneContext {
    public static function observe(SimulationMatch $match,array $event,array $directRoles) {
        $attack=(int)$event['team_id'];$players=array();$options=array();$keepers=array();
        $active=array();foreach(array($match->homeTeam,$match->guestTeam) as $team)
            foreach((array)$team->positionsAndPlayers as $line)foreach((array)$line as $p)
                if($p instanceof SimulationPlayer && !$p->medicalAbsence)$active[(int)$p->id]=(int)$team->id;
        // Historical creators/originators are not proof of present co-location.
        foreach($directRoles as $role=>$p) {
            if(!in_array($role,array('actor','passer','receiver','target','shooter','scorer','winner','loser','defender','opponent','interceptor','fouled','offender','runner','presser','last_touch_player','goalkeeper','goalie','support'),true))continue;
            $id=(int)($p['id']??0);$team=(int)($p['team_id']??0);
            if(!$id || !isset($active[$id]) || $active[$id]!==$team)continue;
            $person=array('id'=>$id,'name'=>$p['name']??'','team_id'=>$team,'position'=>$p['position']??null,
                'roles'=>array($role),'action_zone'=>$event['zone'],'individual_zone'=>null,
                'observed_event_id'=>(int)$event['event_id'],'location_evidence'=>'action_participant_not_individual_coordinate');
            $person['ball_relation']=array('passer'=>'releases_ball','receiver'=>'intended_receiver','interceptor'=>'intercepts_ball',
                'shooter'=>'strikes_ball','defender'=>'contests_action','fouled'=>'affected_player','offender'=>'opposing_action')[$role]??'direct_action_participant';
            $person['synchrony_evidence']='same_resolved_event_only_no_inferred_surrounding_players';
            if(in_array($role,array('goalkeeper','goalie'),true)){$keepers[$id]=$person;continue;}
            if($role==='support'){$options[$id]=$person;continue;}
            if(isset($players[$id]))$players[$id]['roles'][]=$role;else $players[$id]=$person;
        }
        $attackers=array();$defenders=array();foreach($players as $p) {
            if($p['team_id']===$attack)$attackers[]=$p;else $defenders[]=$p;
        }
        $ball=$event['match_snapshot']['possession_team_id']??null;
        $holder=$match->getPlayerWithBall();
        return array('version'=>1,'mode'=>'observational_stage_a','scene_id'=>(int)$event['scene_id'],'attack_id'=>(int)$event['attack_id'],
            'event_id'=>(int)$event['event_id'],'time'=>array('minute'=>(int)$event['minute'],'sequence'=>(int)$event['event_id'],'seconds'=>null),
            'possession_team_id'=>$ball,'ball_carrier_id'=>$holder instanceof SimulationPlayer?(int)$holder->id:null,
            'zone'=>$event['zone'],'attackers'=>$attackers,'defenders'=>$defenders,'goalkeepers'=>array_values($keepers),
            'stage_b_readiness'=>array('shared_event_time'=>true,'direct_roles_observed'=>true,
                'complete_occupancy'=>false,'unknown_player_positions'=>array_values(array_diff(array_keys($active),array_keys($players),array_keys($keepers),array_keys($options)))),
            'available_options'=>array_values($options),'movement_events'=>array(),
            'overload'=>array('attackers'=>null,'defenders'=>null,'verified'=>false,'reason'=>'complete_simultaneous_zone_occupancy_not_observed'),
            'source_event_ids'=>array((int)$event['event_id']));
    }
    /** Complete, same-instant occupancy from the discrete physical provider. */
    public static function certifyOccupancy(SimulationMatch $match,array $event,array $snapshot) {
        $out=self::observe($match,$event,array());$expected=array();
        if(($snapshot['phase']??'')==='shootout') {
            $out['mode']='physical_shootout_snapshot';$out['shootout_occupancy']=$snapshot;
            $out['overload']=array('attackers'=>null,'defenders'=>null,'verified'=>false,'reason'=>'shootout_is_not_an_open_play_overload');return $out;
        }
        foreach(array($match->homeTeam,$match->guestTeam) as $team)foreach((array)$team->positionsAndPlayers as $line)foreach((array)$line as $p)
            if($p instanceof SimulationPlayer && !$p->medicalAbsence && $p->position!==PLAYER_POSITION_GOALY)$expected[(int)$p->id]=(int)$team->id;
        if(($snapshot['source']??'')!=='physical_engine' || (int)($snapshot['event_id']??0)!==(int)$event['event_id'])return $out;
        $known=array();$attackers=array();$defenders=array();
        foreach($snapshot['players']??array() as $p) {
            $id=(int)($p['id']??0);$team=(int)($p['team_id']??0);
            if(!isset($expected[$id]) || isset($known[$id]) || $expected[$id]!==$team || empty($p['name'])
                || !preg_match('/^[DAM][LMR]$/',(string)($p['canonical_zone']??''))
                || (int)($p['observed_event_id']??0)!==(int)$event['event_id'])return $out;
            $known[$id]=true;
            if(($snapshot['interaction_region']['kind']??'')==='ball_radius') {
                if(DiscretePitchState::distance($p['cell'],$snapshot['interaction_region']['center'])>$snapshot['interaction_region']['radius_cells'])continue;
            } elseif($p['canonical_zone']!==($snapshot['scene_zone']??''))continue;
            $role=$p['participation']??'';
            if($team===(int)$event['team_id'] && !in_array($role,array('ball_carrier','pass_option'),true))return $out;
            if($team!==(int)$event['team_id'] && $role!=='covering_defender')return $out;
            $p['individual_zone']=$p['canonical_zone'];$p['location_evidence']='physical_engine_same_instant_explicit_region';
            if($team===(int)$event['team_id'])$attackers[]=$p;else $defenders[]=$p;
        }
        if(count($known)!==count($expected) || !$attackers || !$defenders)return $out;
        $out['mode']='physical_zone_snapshot';$out['zone']=$snapshot['scene_zone'];$out['attackers']=$attackers;$out['defenders']=$defenders;
        $out['active_outfield_ids']=$expected;
        $out['interaction_region']=$snapshot['interaction_region']??null;
        $active=DiscretePitchState::players($match);$out['goalkeepers']=array();
        foreach($snapshot['goalkeepers']??array() as $keeper) {
            $id=(int)($keeper['id']??0);$cell=$keeper['cell']??null;
            if(!isset($active[$id]) || $active[$id]->position!==PLAYER_POSITION_GOALY
                || (int)($keeper['team_id']??0)!==(int)$active[$id]->team->id || !is_array($cell) || count($cell)!==2
                || $cell[0]<0 || $cell[0]>DiscretePitchState::LENGTH || $cell[1]<0 || $cell[1]>DiscretePitchState::WIDTH)continue;
            $keeper['name']=$active[$id]->name;$keeper['observed_event_id']=(int)$event['event_id'];
            $keeper['location_evidence']='physical_engine_same_instant_cell';$out['goalkeepers'][]=$keeper;$known[$id]=true;
        }
        $unknown=array_values(array_diff(array_keys($active),array_keys($known)));
        $out['stage_b_readiness']=array('shared_event_time'=>true,'direct_roles_observed'=>true,
            'complete_outfield_occupancy'=>true,'complete_occupancy'=>!$unknown,'unknown_player_positions'=>$unknown);
        $out['overload']=array('attackers'=>count($attackers),'defenders'=>count($defenders),'verified'=>true,
            'reason'=>'complete_active_outfield_occupancy_same_event','complete_zone_occupancy'=>true);
        return $out;
    }
}
