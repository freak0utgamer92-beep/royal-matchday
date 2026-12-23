<?php
require_once __DIR__.'/../classes/services/ClubGroundLevelPolicy.class.php';
$cases = array(0=>0,4999999=>0,5000000=>1,25000000=>2,75000000=>3,200000000=>4,500000000=>5,750000000=>6);
foreach($cases as $value=>$expected) {
    if(ClubGroundLevelPolicy::suggest($value)!==$expected)throw new RuntimeException('Grenzwert fehlgeschlagen: '.$value);
}
if(ClubGroundLevelPolicy::effective(900000000,2)!==2)throw new RuntimeException('Admin-Override fehlgeschlagen');
if(ClubGroundLevelPolicy::suggest(null)!==null)throw new RuntimeException('Unbekannter Marktwert darf nicht geschätzt werden');
$a=array('asset_id'=>12,'architecture_style'=>'brick','level'=>1,'x'=>10);
$b=$a;$b['level']=6;
if(ClubGroundLevelPolicy::visualIdentity($a)!==ClubGroundLevelPolicy::visualIdentity($b))throw new RuntimeException('Ausbau verändert Architektur');
echo "OK: Marktwertgrenzen, Admin-Override, Architektur-Invarianz\n";
