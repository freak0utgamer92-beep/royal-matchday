<?php
/** Bounded lossless ledger encoding. Plain historical JSON remains readable. */
final class MatchEventContextCodec {
    const LIMIT=8388608;
    public static function encode(array $event) {
        $json=json_encode($event,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(($event['flags']['physical_model']??'')!=='discrete_pitch_v1'
            && !(function_exists('getConfig') && getConfig('sim_strategy','')==='DiscreteSpatialMatchStrategy'))return $json;
        if(strlen($json)>self::LIMIT)throw new LengthException('Physical event exceeds bounded ledger size');
        $packed=base64_encode(gzcompress($json,6));
        return json_encode(array('match_event_codec'=>'zlib_base64_v1','bytes'=>strlen($json),'sha256'=>hash('sha256',$json),'payload'=>$packed),JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
    public static function decode($raw) {
        $event=json_decode((string)$raw,true);
        if(!is_array($event))return array(); // Historical nullable/plain contexts.
        if(!isset($event['match_event_codec']))return $event;
        if($event['match_event_codec']!=='zlib_base64_v1' || !is_int($event['bytes']??null) || $event['bytes']<2 || $event['bytes']>self::LIMIT)
            throw new UnexpectedValueException('Unsupported or oversized event encoding');
        $packed=base64_decode($event['payload']??'',true);
        if($packed===false)throw new UnexpectedValueException('Invalid encoded event');
        $json=@gzuncompress($packed,self::LIMIT);
        if($json===false || strlen($json)!==$event['bytes'] || !hash_equals((string)$event['sha256'],hash('sha256',$json)))
            throw new UnexpectedValueException('Corrupt event context');
        $decoded=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($decoded))throw new UnexpectedValueException('Decoded event is not an object');
        return $decoded;
    }
}
