<?php
/** Actual entry/exit snapshots of executed operations; no inferred movements. */
final class PhysicalActionAudit {
    public static function begin(SimulationMatch $m,$kind) {
        $id=++$m->physicalActionSequence;$parent=end($m->physicalActionStack);
        $m->physicalActionStack[]=array('action_id'=>$id,'parent_action_id'=>$parent['action_id']??null,
            'kind'=>$kind,'before'=>PossessionPhaseService::snapshot($m));return $id;
    }
    public static function end(SimulationMatch $m,$id) {
        $a=array_pop($m->physicalActionStack);
        if(!$a || $a['action_id']!==$id)throw new LogicException('Physical action stack mismatch');
        $a['after']=PossessionPhaseService::snapshot($m);
        $a['source_event_ids']=$a['after']['after_event_id']>$a['before']['after_event_id']
            ?range($a['before']['after_event_id']+1,$a['after']['after_event_id']):array();
        $a['after_includes_restart']=!empty($a['resolved_restarts']);
        if($a['after_includes_restart'])$a['after_state_semantics']='post_goal_kickoff_not_shot_ball_recovery';
        $a['evidence']='actual_operation_entry_exit_no_interpolated_movements';
        $m->physicalActionReceipts[]=$a;$m->pendingPhysicalActionReceipts[]=$a;
        if(count($m->physicalActionReceipts)>512)array_shift($m->physicalActionReceipts);
        if(count($m->pendingPhysicalActionReceipts)>64){array_shift($m->pendingPhysicalActionReceipts);$m->droppedPhysicalActionReceipts++;}
    }
    public static function restart(SimulationMatch $m,$kind) {
        $restart=array('kind'=>$kind,'state'=>PossessionPhaseService::snapshot($m));
        foreach($m->physicalActionStack as &$action)$action['resolved_restarts'][]=$restart;
        unset($action);
    }
    public static function stamp(SimulationMatch $m,array &$e) {
        $active=end($m->physicalActionStack);$e['physical_action_id']=$active['action_id']??null;
        $e['physical_action_checkpoint']=array('sequence'=>$m->physicalActionSequence,'dropped'=>$m->droppedPhysicalActionReceipts);
        $e['completed_action_receipts']=$m->pendingPhysicalActionReceipts;$m->pendingPhysicalActionReceipts=array();
    }
    public static function restore(SimulationMatch $m,array $events) {
        foreach($events as $e)$m->physicalActionSequence=max($m->physicalActionSequence,(int)($e['physical_action_checkpoint']['sequence']??0));
    }
}
