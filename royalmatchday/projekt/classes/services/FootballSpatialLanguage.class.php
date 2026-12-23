<?php
/** Conservative translation of known cells/zones. Never chooses a random place. */
final class FootballSpatialLanguage {
    public static function zone($zone) {
        return array('DL'=>'auf der linken Abwehrseite','DM'=>'in der eigenen Hälfte','DR'=>'auf der rechten Abwehrseite',
            'ML'=>'auf der linken Seite','MM'=>'im Mittelfeld','MR'=>'auf der rechten Seite',
            'AL'=>'auf dem linken Flügel','AM'=>'im Angriff','AR'=>'auf dem rechten Flügel')[str_replace('-','',strtoupper((string)$zone))]??'';
    }
    public static function shot(array $e) {
        $f=$e['flags']??array();
        if(!empty($f['inside_box']))return 'im Strafraum';
        $distance=(int)($f['shot_distance_m']??0);
        if ($distance>=35) return 'aus rund '.$distance.' Metern';
        if ($distance>=18) return 'aus der zweiten Reihe';
        return self::zone($e['zone']??'');
    }
    public static function target(array $e) {
        $f=$e['flags']['shot_flight']??array();if(($f['model']??'')!==SpatialShotFlight::MODEL)return '';
        $a=$f['execution'];
        if(empty($a['inside_goal_frame']))return ($a['miss']??'')==='over'?'über die Latte':
            ($a['x']<0?'links am Tor vorbei':'rechts am Tor vorbei');
        $height=array('low'=>'flach','middle'=>'halbhoch','high'=>'hoch')[$a['height']];
        $goal=($e['event_type']??'')==='goal' || (($e['event_type']??'')==='penalty' && ($e['outcome']??'')==='goal');
        if($a['side']==='centre')return $height.($goal?' in die Tormitte':' auf die Tormitte');
        return $height.' '.($goal?array('left'=>'ins linke Eck','centre'=>'mittig ins Tor','right'=>'ins rechte Eck'):
            array('left'=>'auf die linke Torecke','centre'=>'auf die Tormitte','right'=>'auf die rechte Torecke'))[$a['side']];
    }
}
