<?php
/** Observes a pre-whistle state; no random draws or player movement. */
final class SpatialAttackOpportunity {
    const MODEL='discrete_opportunity_v1';
    public static function capture(SimulationMatch $m,SimulationPlayer $carrier,SimulationPlayer $offender) {
        $s=$m->spatialState;$active=DiscretePitchState::players($m);$ball=$s['ball'];
        $relative=DiscretePitchState::relative($m,$carrier->team->id,$ball);
        $controls=$m->getPlayerWithBall() && $m->getPlayerWithBall()->id===$carrier->id
            && isset($s['players'][$carrier->id]) && $s['players'][$carrier->id]===$ball;
        $source=null;foreach(array_reverse(StandardMatchEventService::physicalHistory($m)) as $event)
            if($event['event_id']===$s['last_event_id']){$source=$event;break;}
        $motion=null;
        if($source && (int)($source['ball_state']['carrier_id']??0)===(int)$carrier->id) {
            if($source['event_type']==='ball_carry' && (int)($source['roles']['actor']['id']??0)===(int)$carrier->id
                && isset($source['flags']['start_cell'],$source['flags']['end_cell']))
                $motion=array($source['flags']['start_cell'],$source['flags']['end_cell']);
            elseif(in_array($source['event_type'],array('pass_completed','long_pass_completed'),true)
                && (int)($source['roles']['receiver']['id']??0)===(int)$carrier->id && isset($source['flags']['pass_path']))
                $motion=array($source['flags']['pass_path']['source_cell'],$source['flags']['pass_path']['target_cell']);
        }
        $toward=false;if($motion) {
            $from=DiscretePitchState::relative($m,$carrier->team->id,$motion[0]);
            $to=DiscretePitchState::relative($m,$carrier->team->id,$motion[1]);$toward=$to[0]>$from[0];
        }
        $cover=array();$keepers=array();$support=array();
        foreach($active as $id=>$player) {
            $cell=$s['players'][$id];$r=DiscretePitchState::relative($m,$carrier->team->id,$cell);
            $person=array('id'=>$id,'name'=>$player->name,'team_id'=>$player->team->id,'cell'=>$cell,'relative_cell'=>$r);
            if($player->team->id!==$carrier->team->id) {
                if($player->position===PLAYER_POSITION_GOALY)$keepers[]=$person;
                elseif($id!==$offender->id && $r[0]>=$relative[0] && abs($r[1]-$relative[1])<=1)$cover[]=$person;
            } elseif($id!==$carrier->id && $player->position!==PLAYER_POSITION_GOALY
                && $r[0]>=$relative[0] && DiscretePitchState::distance($cell,$ball)<=3)$support[]=$person;
        }
        $central=$relative[1]>=1 && $relative[1]<=3;
        $obvious=$controls && $toward && $relative[0]>=9 && $central && !$cover;
        // A nearby forward option alone is not evidence of a promising attack
        // when the defending side still has substantial cover in the corridor.
        $promising=$controls && $toward && $relative[0]>=7 && (($support && count($cover)<=2) || ($central && count($cover)<=1));
        return array('model'=>self::MODEL,'verified'=>true,'tick'=>$s['tick'],'action_ordinal'=>$s['action_ordinal'],
            'source_event_id'=>$source['event_id']??0,'ball_cell'=>$ball,'zone_reference_team_id'=>$carrier->team->id,
            'carrier_id'=>$carrier->id,'offender_id'=>$offender->id,'controlled_ball'=>$controls,'relative_ball_cell'=>$relative,
            'recorded_motion'=>$motion,'direction_evidence_available'=>$motion!==null,'toward_goal'=>$toward,'covering_outfield_defenders'=>$cover,'goalkeepers'=>$keepers,
            'forward_support'=>$support,'denies_obvious_opportunity'=>$obvious,'stops_promising_attack'=>$promising,
            'criteria'=>array('obvious_min_progress'=>9,'promising_min_progress'=>7,'cover_corridor_half_width_cells'=>1,
                'obvious_requires_no_other_cover'=>true,'promising_max_cover_with_support'=>2,'support_radius_cells'=>3,'units'=>'simulation_cells_not_measured_coordinates'));
    }
}
