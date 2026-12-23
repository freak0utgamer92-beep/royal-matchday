<?php
/** Counts physical ledger outcomes; never attributes a failure causally to a manager instruction. */
final class TacticsV2Statistics {
    public static function build(array $rows, array $match): array {
        $ids=array('home'=>(int)($match['match_home_id']??0),'guest'=>(int)($match['match_guest_id']??0));
        $data=array();$seen=array();$enabled=false;$riskSeen=array('home'=>false,'guest'=>false);
        foreach($ids as $side=>$id)$data[$side]=array_fill_keys(array('actions_left','actions_center','actions_right','depth_ok','depth_failed','dribble_attempts','dribble_ok','overloads','regains_defense','regains_midfield','regains_attack','passes_safe_ok','passes_safe_failed','passes_balanced_ok','passes_balanced_failed','passes_risky_ok','passes_risky_failed'),0);
        foreach($rows as $row) {
            $e=isset($row['event_context'])?json_decode((string)$row['event_context'],true):$row;
            if(!is_array($e) || ($e['flags']['physical_model']??'')!=='discrete_pitch_v1' || !empty($e['flags']['penalty_shootout']))continue;
            $id=(int)($e['event_id']??0);if($id>0&&isset($seen[$id]))continue;if($id>0)$seen[$id]=true;
            $f=$e['flags']??array();$enabled=$enabled||isset($f['tactics_v2']);
            $side=array_search((int)($e['team_id']??0),$ids,true);if($side===false)continue;
            $type=$e['event_type']??'';$zone=(string)($e['zone']??'');
            if(preg_match('/^A([LCMR])$/D',$zone,$m) && in_array($type,array('pass_completed','long_pass_completed','pass_intercepted','dribble_completed','shot','goal'),true)) {
                $data[$side]['actions_'.array('L'=>'left','C'=>'center','M'=>'center','R'=>'right')[$m[1]]]++;
            }
            if(isset($f['numerical_attackers'],$f['numerical_defenders']) && $f['numerical_attackers']>$f['numerical_defenders'] && in_array($type,array('pass_completed','long_pass_completed','pass_intercepted','dribble_completed','shot','goal'),true))$data[$side]['overloads']++;
            if(in_array($type,array('pass_completed','long_pass_completed','pass_intercepted'),true)) {
                if(($f['pass_path']['model']??'')==='discrete_through_pass_race_v1')$data[$side][$type==='pass_intercepted'?'depth_failed':'depth_ok']++;
                $risk=$f['tactics_v2']['team']['buildup_risk']??null;if($risk!==null)$riskSeen[$side]=true;
                if(in_array($risk,array('safe','balanced','risky'),true))$data[$side]['passes_'.$risk.($type==='pass_intercepted'?'_failed':'_ok')]++;
            }
            if(isset($f['dribble_resolution']['attacker_id'])) {
                $attacker=(int)$f['dribble_resolution']['attacker_id'];$attackerSide=null;
                foreach($e['roles']??array() as $role)if((int)($role['id']??0)===$attacker)$attackerSide=array_search((int)($role['team_id']??0),$ids,true);
                if($attackerSide!==null&&$attackerSide!==false){$data[$attackerSide]['dribble_attempts']++;if(!empty($f['dribble_resolution']['succeeded']))$data[$attackerSide]['dribble_ok']++;}
            }
            $winnerSide=null;
            if($type==='duel_ball_won')$winnerSide=$side;
            if($type==='pass_intercepted')$winnerSide=array_search((int)($e['roles']['interceptor']['team_id']??0),$ids,true);
            if($winnerSide!==null&&$winnerSide!==false) {
                $band=substr($zone,0,1);if($winnerSide!==$side)$band=array('A'=>'D','D'=>'A','M'=>'M')[$band]??'';
                $key=array('D'=>'defense','M'=>'midfield','A'=>'attack')[$band]??null;
                if($key)$data[$winnerSide]['regains_'.$key]++;
            }
        }
        if(!$enabled)return array();
        $labels=array('actions_left'=>'Offensive Ballaktionen links','actions_center'=>'Offensive Ballaktionen zentral','actions_right'=>'Offensive Ballaktionen rechts','depth_ok'=>'Erreichte Tiefenpässe','depth_failed'=>'Abgefangene Tiefenpässe','dribble_attempts'=>'Dribblingversuche','dribble_ok'=>'Erfolgreiche Dribblings','overloads'=>'Ballaktionen in lokaler Überzahl','regains_defense'=>'Ballgewinne im Abwehrdrittel','regains_midfield'=>'Ballgewinne im Mittelfeld','regains_attack'=>'Ballgewinne im Angriffsdrittel','passes_safe_ok'=>'Angekommene Pässe bei sicherem Aufbau','passes_safe_failed'=>'Abgefangene Pässe bei sicherem Aufbau','passes_balanced_ok'=>'Angekommene Pässe bei ausgewogenem Aufbau','passes_balanced_failed'=>'Abgefangene Pässe bei ausgewogenem Aufbau','passes_risky_ok'=>'Angekommene Pässe bei riskantem Aufbau','passes_risky_failed'=>'Abgefangene Pässe bei riskantem Aufbau');
        $result=array();foreach($labels as $key=>$label)$result[]=array('label'=>$label,'home'=>str_starts_with($key,'passes_')&&!$riskSeen['home']?null:$data['home'][$key],'guest'=>str_starts_with($key,'passes_')&&!$riskSeen['guest']?null:$data['guest'][$key]);
        return $result;
    }
}
