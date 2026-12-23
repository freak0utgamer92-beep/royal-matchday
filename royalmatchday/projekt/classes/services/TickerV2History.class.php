<?php
/** Restore editorial output history after a worker restart, without gameplay state. */
final class TickerV2History {
    private static $loaded=array();
    public static function reset($db,$matchId) { unset(self::$loaded[spl_object_hash($db).':'.(int)$matchId]); }
    public static function restore(DbConnection $db,SimulationMatch $match) {
        $key=spl_object_hash($db).':'.(int)$match->id;
        if(isset(self::$loaded[$key])) return;
        self::$loaded[$key]=true;
        if(!StandardMatchEventService::storageColumnsAvailable($db)) return;
        $result=$db->connection->query('SELECT event_context FROM matchreport WHERE match_id='.(int)$match->id.' ORDER BY minute DESC,id DESC LIMIT 200');
        if(!$result)return;
        $outputs=array();
        while($row=$result->fetch_array()) {
            $event=json_decode((string)($row['event_context']??''),true);
            if(empty($match->v21PrematchDecision) && !empty($event['flags']['prematch_decision']))$match->v21PrematchDecision=$event['flags']['prematch_decision'];
            if(isset($event['ticker_v2']))$outputs[]=$event['ticker_v2'];
        }
        $result->free();
        $outputs=array_reverse($outputs);
        TickerV2Pipeline::restoreHistory($match->id,$outputs);
        if(!isset($match->tickerV2PhaseState)) {
            $state=array('candidate'=>null,'announced'=>array(),'last_announcement'=>-20,'count'=>0);
            foreach($outputs as $v)if(($v['event_type']??'')==='match_phase') {
                $phase=$v['scene_context']['flags']['phase_evidence']??null;
                if($phase){$state['candidate']=$phase;$state['announced'][$phase['phase_type']]=(int)$v['minute'];$state['last_announcement']=(int)$v['minute'];$state['count']++;}
            }
            $match->tickerV2PhaseState=$state;
        }
    }
}
