<?php
/** Apply existing manager-command revisions, never stale aggregate snapshots. */
final class SpatialLiveInputs {
    public static function apply(SimulationMatch $m,DbConnection $db,array $fresh) {
        if($m->isCompleted)return;
        DiscretePitchState::initialize($m);$active=DiscretePitchState::players($m);
        foreach(array('home'=>$m->homeTeam,'guest'=>$m->guestTeam) as $side=>$team) {
            $prefix='match_'.$side.'_';$revision=(int)($fresh[$prefix.'offensive_changed']??0);
            $previous=$m->spatialState['manager_input_revisions'][$team->id]??null;
            if($previous===null && $m->minute<1)$previous=$revision;
            if($revision>(int)$previous) {
                $team->tacticsV2Manual=true;
                foreach(array('offensive'=>'offensive','tactic_def'=>'tacticDef','tactic_mid'=>'tacticMid','tactic_att'=>'tacticAtt',
                    'press_def'=>'pressDef','press_mid'=>'pressMid','press_att'=>'pressAtt','formation_preset'=>'formationPreset','setup'=>'setup',
                    'tactics_v2'=>'tacticsV2','longpasses'=>'longPasses','counterattacks'=>'counterattacks','tempo'=>'tempo','buildup_risk'=>'buildupRisk',
                    'defensive_width'=>'defensiveWidth','attacking_width'=>'attackingWidth','attack_focus'=>'attackFocus',
                    'management_lead'=>'managementLead','management_trailing_70'=>'managementTrailing70','management_trailing_85'=>'managementTrailing85') as $key=>$property)
                    if(array_key_exists($prefix.$key,$fresh))$team->$property=$fresh[$prefix.$key];
                $rows=$db->querySelect('spieler_id,position_main,position,w_staerke','spiel_berechnung','spiel_id=%d AND team_id=%d',array($m->id,$team->id));
                $mapping=SimulationHelper::getPositionsMapping();
                while($row=$rows->fetch_array()) {
                    $p=$active[(int)$row['spieler_id']]??null;if(!$p || $p->team->id!==$team->id)continue;
                    $position=$mapping[$row['position_main']]??null;if($position===null || (string)$position!==(string)$row['position'])throw new LogicException('Invalid saved live position');
                    foreach($team->positionsAndPlayers as &$line)$line=array_values(array_filter($line,function($q)use($p){return $q->id!==$p->id;}));unset($line);
                    $p->mainPosition=$row['position_main'];$p->position=$position;$p->strength=(int)$row['w_staerke'];$team->positionsAndPlayers[$position][]=$p;
                }
                $rows->free();
                if(count($team->positionsAndPlayers[PLAYER_POSITION_GOALY]??array())!==1)throw new LogicException('Live position change must retain exactly one goalkeeper');
            }
            $m->spatialState['manager_input_revisions'][$team->id]=max((int)$previous,$revision);
            if(!empty($team->humanManaged) && array_key_exists($side.'_sub1_out',$fresh)) {
                $slots=array();for($n=1;$n<=5;$n++)foreach(array('out','in','minute','condition','position') as $key)
                    $slots[$n][$key]=$fresh[$side.'_sub'.$n.'_'.$key]??null;
                $signature=hash('sha256',json_encode($slots));$old=$m->spatialState['manager_substitution_signatures'][$team->id]??null;
                if($old!==$signature && $m->minute>0) {
                    $bench=array();foreach($team->playersOnBench as $p)$bench[$p->id]=$p;
                    $plans=array();$usedIn=array();$usedOut=array();
                    foreach($slots as $slot) {
                        $out=$active[(int)$slot['out']]??null;$in=$bench[(int)$slot['in']]??null;$minute=(int)$slot['minute'];
                        if(!$out || $out->team->id!==$team->id || !$in || $in->injured || $minute<1 || $minute>=SimulationHelper::SUB_MINUTE_DEFERRED
                            || isset($usedIn[$in->id]) || isset($usedOut[$out->id]))continue;
                        $plans[]=new SimulationSubstitution($minute,$in,$out,$slot['condition'],$slot['position']);
                        $usedIn[$in->id]=true;$usedOut[$out->id]=true;
                    }
                    $team->substitutions=$plans;
                }
                $m->spatialState['manager_substitution_signatures'][$team->id]=$signature;
            }
            foreach(array('freekickplayer'=>'freeKickPlayer','corner_left_player'=>'cornerLeftPlayer','corner_right_player'=>'cornerRightPlayer',
                'freekick_left_player'=>'freeKickLeftPlayer','freekick_right_player'=>'freeKickRightPlayer','penalty_player'=>'penaltyPlayer') as $key=>$property)
                if(array_key_exists($prefix.$key,$fresh)) {
                    $p=$active[(int)$fresh[$prefix.$key]]??null;$team->$property=$p && $p->team->id===$team->id?$p:null;
                }
        }
    }
}
