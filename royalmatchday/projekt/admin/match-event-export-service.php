<?php
/** Read-only, staged export: never return a successful truncated trace. */
final class AdminMatchEventExport {
    const MAX_BYTES=134217728;
    const MAX_ROWS=20000;
    public static function build(DbConnection $db,$matchId) {
        $id=(int)$matchId;if($id<1)throw new InvalidArgumentException('Ungültige Spiel-ID.');
        $stream=tmpfile();if(!$stream)throw new RuntimeException('Die Exportdatei konnte nicht vorbereitet werden.');
        $bytes=0;$counts=array('engine_events'=>0,'public_reports'=>0);$rulesets=array();$sql=$db->connection;
        $sql->begin_transaction(MYSQLI_TRANS_START_READ_ONLY|MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
        try {
            $result=$sql->query('SELECT event_id,context_json FROM standard_match_event WHERE match_id='.$id.' ORDER BY event_id',MYSQLI_USE_RESULT);
            try {while($row=$result->fetch_assoc()) {
                $event=MatchEventContextCodec::decode($row['context_json']);
                if(!$event || (int)($event['event_id']??0)!==(int)$row['event_id'])throw new RuntimeException('Ein gespeichertes Ereignis ist unvollständig; der Export wurde abgebrochen.');
                if(!empty($event['flags']['decision_incident']['ruleset']))$rulesets[$event['flags']['decision_incident']['ruleset']]=true;
                self::line($stream,array('kind'=>'engine_event','event'=>$event),$bytes);$counts['engine_events']++;
                if($counts['engine_events']>self::MAX_ROWS)throw new LengthException('Zu viele Ereignisse für einen einzelnen Export.');
            }} finally {$result->free();}
            if(!$counts['engine_events'])foreach(NativeMatchArchiveService::rows($db,$id) as $row) {
                $event=MatchEventContextCodec::decode($row['context_json']);
                if(!empty($event['flags']['decision_incident']['ruleset']))$rulesets[$event['flags']['decision_incident']['ruleset']]=true;
                self::line($stream,array('kind'=>'engine_event','event'=>$event),$bytes);$counts['engine_events']++;
                if($counts['engine_events']>self::MAX_ROWS)throw new LengthException('Zu viele Ereignisse für einen einzelnen Export.');
            }
            if(!$counts['engine_events'])throw new OutOfBoundsException('Für dieses Spiel sind noch keine Spielereignisse gespeichert.');
            $result=$sql->query('SELECT event_id,minute,custom_text,event_context FROM matchreport WHERE match_id='.$id.' ORDER BY id',MYSQLI_USE_RESULT);
            try {while($row=$result->fetch_assoc()) {
                self::line($stream,array('kind'=>'public_report','event_id'=>(int)$row['event_id'],'minute'=>(int)$row['minute'],
                    'text'=>$row['custom_text'],'context'=>MatchEventContextCodec::decode($row['event_context'])),$bytes);
                $counts['public_reports']++;if($counts['public_reports']>self::MAX_ROWS)throw new LengthException('Zu viele Tickerzeilen für einen einzelnen Export.');
            }} finally {$result->free();}
            if(!$counts['public_reports'])foreach(NativeMatchArchiveService::rows($db,$id,'public_report') as $row) {
                self::line($stream,array('kind'=>'public_report','event_id'=>(int)$row['event_id'],'minute'=>(int)$row['minute'],
                    'text'=>$row['custom_text'],'context'=>MatchEventContextCodec::decode($row['event_context'])),$bytes);
                $counts['public_reports']++;if($counts['public_reports']>self::MAX_ROWS)throw new LengthException('Zu viele Tickerzeilen für einen einzelnen Export.');
            }
            $sql->commit();rewind($stream);
            return array('stream'=>$stream,'bytes'=>$bytes,'counts'=>$counts,'match_id'=>$id,'recorded_rulesets'=>array_keys($rulesets));
        } catch(Throwable $e){$sql->rollback();fclose($stream);throw $e;}
    }
    private static function line($stream,array $value,&$bytes) {
        $line=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        $bytes+=strlen($line);if($bytes>self::MAX_BYTES)throw new LengthException('Der vollständige Export überschreitet die zulässige Dateigröße. Es wurde keine Teildatei ausgegeben.');
        if(fwrite($stream,$line)!==strlen($line))throw new RuntimeException('Die Exportdatei konnte nicht vollständig geschrieben werden.');
    }
}
