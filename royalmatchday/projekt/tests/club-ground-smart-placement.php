<?php
if(PHP_SAPI!=='cli')exit(1);
spl_autoload_register(function($c){$f=__DIR__.'/../classes/services/'.$c.'.class.php';if(is_file($f))require_once $f;});
require_once __DIR__.'/../classes/services/ClubGroundSmartPlacement.class.php';
require_once __DIR__.'/../classes/services/ClubGroundArchitecture.class.php';
require_once __DIR__.'/../classes/services/ClubGroundScene.class.php';
require_once __DIR__.'/../classes/services/ClubGroundAutoComposition.class.php';
$s=ClubGroundScene::blank('Test','training');
$r=ClubGroundSmartPlacement::apply($s,'club');
if(count($r['slots'])!==0||count($r['generator']['placement_suggestions'])!==5)throw new Exception('No geodata must not fabricate slots');
$s['objects'][]=['id'=>'existing_office','name'=>'Verwaltung','kind'=>'building','layer'=>'buildings','x'=>100,'y'=>100,'width'=>180,'height'=>120,'geo'=>['osm_type'=>'way','osm_id'=>123]];
$r=ClubGroundSmartPlacement::apply($s,'club');
if($r['generator']['placement_suggestions'][0]['type']!=='existing_building_candidate')throw new Exception('existing building reuse');
foreach($r['slots'] as $slot){if($slot['released']||$slot['reviewed']||$slot['decision']!=='pending')throw new Exception('unauthorized slot release');}
$s['objects'][]=['id'=>'grass','kind'=>'vegetation','x'=>300,'y'=>110,'width'=>280,'height'=>230,'geo'=>['tags'=>['landuse'=>'grass']]];
$s['objects'][]=['id'=>'road','kind'=>'road','x'=>280,'y'=>100,'width'=>12,'height'=>260];
$s['objects'][]=['id'=>'parking','kind'=>'decoration','x'=>310,'y'=>125,'width'=>110,'height'=>90,'geo'=>['category'=>'parking']];
$r=ClubGroundSmartPlacement::apply($s,'club');
if(!$r['slots'])throw new Exception('No suggestion for eligible mapped land');
foreach($r['slots'] as $slot){
 if($slot['released']||ClubGroundSmartPlacement::collision($slot,array_slice($s['objects'],2),0))throw new Exception('Unsafe site reservation');
}
echo "PASS conservative placement\n";
