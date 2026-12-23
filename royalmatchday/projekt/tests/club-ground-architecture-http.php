<?php
// LOCAL TRANSPORT FIXTURE ONLY. The colored test PNG is NOT architecture.
if(PHP_SAPI!=='cli-server'){http_response_code(403);exit;}
$mode=trim($_SERVER['REQUEST_URI'],'/');
if($mode==='timeout')sleep(6);
if($mode==='failure'){http_response_code(502);echo 'fixture';exit;}
$p=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);
$features=array();foreach(ClubGroundArchitectureFixtureFeatures()as$key)$features[$key]=array('description'=>'TRANSPORTTEST, keine Bildanalyse: '.$key,'certainty'=>'unknown','reference_ids'=>array());
$im=imagecreatetruecolor(80,60);imagealphablending($im,false);imagesavealpha($im,true);
imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127));
imagefilledrectangle($im,10,10,65,45,imagecolorallocatealpha($im,255,0,180,0));
ob_start();imagepng($im);$bytes=ob_get_clean();
header('Content-Type: application/json');
echo json_encode(array('schema'=>'blueprint-fm.architecture-result.v1','request_id'=>$p['request_id'],
 'geometry_sha256'=>$mode==='wrong'?'wrong':$p['geometry_sha256'],'analysis'=>array('features'=>$features,
 'context'=>array_fill_keys(array('platform','ramps','traffic'),array('status'=>'missing','note'=>'Keine Architekturprüfung im Transporttest.'))),
 'png_base64'=>base64_encode($bytes)),JSON_THROW_ON_ERROR);
function ClubGroundArchitectureFixtureFeatures(){return array('shape','proportions','roof','facade','openings','entrances','condition','identity','placement');}
