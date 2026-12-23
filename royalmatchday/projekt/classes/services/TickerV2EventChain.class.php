<?php
/** Compose only recorded chronological actions. Never infer an unseen pass/run. */
final class TickerV2EventChain {
    public static function isMicroEvent(array $event) {
        $f=$event['flags']??array();
        if(($event['event_type']??'')==='dribble_completed' && !empty($f['after_trick'])
            && (substr($event['zone']??'',0,1)==='A' || !empty($f['counterattack'])))return false;
        if(!empty($f['counterattack']) && ($f['transition_resolution']['progress_cells']??0)>=3)return false;
        return in_array($event['event_type']??'',array('pass_completed','long_pass_completed','dribble_completed','duel_ball_won','possession','ball_carry'),true)
            && (int)($event['attack_id']??0)>0;
    }
    public static function compose(array $output) {
        $s=$output['scene_context'];
        if(!in_array($s['event_type'],array('shot','goal','corner','goalkeeper_sweep'),true))return $output;
        $parts=array();$ids=array();$players=array();$provenance=array();
        foreach($s['event_chain'] as $event) {
            if((int)$event['event_id']>=(int)$s['event_id'] || (int)$event['team_id']!==(int)$s['acting_team_id']
                || (int)($event['attack_id']??0)!==(int)$s['event_chain_id'])continue;
            if($s['minute']-(int)$event['minute']>4)continue;
            $r=$event['roles'];$type=$event['event_type'];$line='';$used=array();
            if($type==='duel_ball_won' && !empty($r['winner']['name']) && (int)$r['winner']['team_id']===(int)$s['acting_team_id']) {
                $line=$r['winner']['name'].' gewinnt den Ball.';$used=array($r['winner']);
            } elseif(in_array($type,array('pass_completed','long_pass_completed'),true)
                && !empty($r['passer']['name']) && !empty($r['receiver']['name'])
                && (int)$r['passer']['team_id']===(int)$s['acting_team_id'] && (int)$r['receiver']['team_id']===(int)$s['acting_team_id']
                && (int)$r['passer']['id']!==(int)$r['receiver']['id']) {
                $cross=in_array($event['flags']['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true);
                $line=$r['passer']['name'].($cross?' flankt auf ':' spielt auf ').$r['receiver']['name'].'.';$used=array($r['passer'],$r['receiver']);
            } elseif(in_array($type,array('dribble_completed','one_vs_one'),true) && ($event['outcome']??'')==='won'
                && ($type==='dribble_completed' || !empty($event['flags']['one_vs_one'])) && !empty($r['winner']['name'])
                && !empty($r['loser']['name']) && (int)$r['winner']['team_id']===(int)$s['acting_team_id']
                && (int)$r['loser']['team_id']===(int)$s['opponent_team_id']) {
                $line=$r['winner']['name'].' setzt sich im Dribbling gegen '.$r['loser']['name'].' durch.';$used=array($r['winner'],$r['loser']);
            } elseif($type==='second_ball' && ($event['outcome']??'')==='won' && !empty($r['winner']['name'])
                && (int)$r['winner']['team_id']===(int)$s['acting_team_id']) {
                $line=$r['winner']['name'].' gewinnt den zweiten Ball.';$used=array($r['winner']);
            } elseif($type==='shot' && ($event['outcome']??'')==='saved' && !empty($r['goalkeeper']['name'])
                && (int)$r['goalkeeper']['team_id']===(int)$s['opponent_team_id']
                && ($s['flags']['rebound_origin']??'')==='goalkeeper') {
                $line=$r['goalkeeper']['name'].' pariert den vorherigen Abschluss.';$used=array($r['goalkeeper']);
            }
            if($line!=='' && !in_array($line,$parts,true)) {
                $parts[]=$line;$ids[]=(int)$event['event_id'];foreach($used as $p)$players[]=(int)$p['id'];
                $provenance[]=array('event_id'=>(int)$event['event_id'],'attack_id'=>(int)$event['attack_id'],
                    'type'=>$type,'outcome'=>$event['outcome'],'player_ids'=>array_column($used,'id'),'clause'=>$line);
            }
            if(count($parts)>=2)break;
        }
        if(!$parts)return $output;
        // A specific library scene may already narrate the build-up. Avoid
        // prepending duplicate creator/assist narratives to those templates.
        if(preg_match('/nach .*Vorarbeit|nach .*Vorlage|erobert .*Ball|gewinnt .*Ball|schaltet .*um/iu',$output['text']))return $output;
        $output['text']=implode(' ',$parts).' '.$output['text'];
        $output['player_ids']=array_values(array_unique(array_merge($output['player_ids'],$players)));
        $output['composition']=array('composed'=>true,'engine_event_ids'=>array_merge($ids,array($s['event_id'])),
            'engine_events_used'=>count($ids)+1,'source_text_id'=>$output['message_id']);
        $output['composition']['fact_provenance']=$provenance;
        return $output;
    }
}
