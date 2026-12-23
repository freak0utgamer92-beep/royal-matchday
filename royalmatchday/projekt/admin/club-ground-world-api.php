<?php
/** Private administrative world API. Admin-only draft and explicit publication operations; never migrates on request. */
define('BASE_FOLDER',__DIR__.'/..');
require BASE_FOLDER.'/admin/adminglobal.inc.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Cross-Origin-Resource-Policy: same-origin');
try{
 if(empty($admin['r_admin'])||!empty($admin['r_demo'])||(int)($admin['id']??0)<1)throw new RuntimeException('Administratorrechte erforderlich; Demo gesperrt.',403);
 if (!getConfig('campus_v3_legacy_spatial',false)) throw new RuntimeException('Der räumliche Vereinsgelände-Editor ist deaktiviert.',410);
 if($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['op']??'')==='visual_asset'){
  $team=filter_var($_GET['team_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$width=filter_var($_GET['w']??0,FILTER_VALIDATE_INT);$hash=(string)($_GET['sha']??'');
  if(!$team||!$id||$width===false||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new InvalidArgumentException('Ungültige private Bildanfrage.');
  session_write_close();$image=(new ClubGroundWorldService($db,(int)$admin['id']))->visualImage($team,$id,$hash,$width);
  header('Content-Type: image/png');header("Content-Security-Policy: default-src 'none'; sandbox");header('Cache-Control: private, max-age=3600, immutable');header('ETag: "'.$hash.'-'.$image['width'].'"');header('Content-Length: '.strlen($image['content']));echo $image['content'];exit;
 }
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new RuntimeException('POST erforderlich.',405);
 if((int)($_SERVER['CONTENT_LENGTH']??0)>16777216)throw new RuntimeException('Masterkarten-Anfrage maximal 16 MiB; Dokument weiterhin maximal 2 MiB.',413);
 if(strpos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)throw new InvalidArgumentException('JSON-Anfrage erforderlich.');
 $input=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
 if(!is_array($input)||array_is_list($input))throw new InvalidArgumentException('JSON-Objekt erforderlich.');
 if(empty($_SESSION['club_ground_csrf'])||!is_string($input['csrf']??null)||!hash_equals($_SESSION['club_ground_csrf'],$input['csrf']))throw new RuntimeException('Formular abgelaufen. Admin-Editor neu öffnen.',403);
 $team=$input['team_id']??null;if(!is_int($team)||$team<1)throw new InvalidArgumentException('Vereins-ID als positive Ganzzahl erforderlich.');
 $op=$input['op']??'';$actor=(int)$admin['id'];session_write_close();$service=new ClubGroundWorldService($db,$actor);
 $version=$input['version']??0;if(!is_int($version)||$version<0)throw new InvalidArgumentException('Ungültige Entwurfsversion.');
 switch($op){
  case 'generation_prepare':
   $current=$service->getForTeam($team);$view=$current?$service->compose($team,$input['document']??null):null;
   if($current&&$version!==(int)$current['edit_version'])throw new RuntimeException('Welt wurde geändert. Neu laden.',409);
   $result=(new ClubGroundWorldGenerator($db))->prepare($team,$current,$view);break;
  case 'generation_research':
   $result=(new ClubGroundResearchService($db))->start($team,$actor,false);break;
  case 'generation_research_step':
   $result=(new ClubGroundResearchService($db))->pumpTeam($team);break;
  case 'generation_create':$result=$service->generatedCreate($team,$input['result']??[]);break;
  case 'generation_import':$result=$service->generatedImport($team,$version,$input['document']??[],$input['result']??[]);break;
  case 'unpublish_world':$result=$service->unpublishWorld($team,$version);break;
  case 'publication_report':$result=$service->publicationReport($team);break;
  case 'publish_world':$result=$service->publishWorld($team,$version,(string)($input['approval']??''));break;
  case 'read':$result=$service->getForTeam($team);break;
  case 'prepare':$result=$service->prepareProfile($team,(string)($input['profile']??''));break;
  case 'validate':$result=$service->validate($team,$input['document']??[]);break;
  case 'compose':$result=$service->compose($team,$input['document']??null);break;
  case 'recognition_prepare':
  case 'recognition_import':
   $current=$service->getForTeam($team);if(!$current||(int)$current['edit_version']!==$version)throw new RuntimeException('Welt wurde geändert. Serverstand laden und Erkennungsauftrag neu exportieren.',409);
   $view=$service->compose($team,$input['document']??null);$manifest=ClubGroundWorldRecognition::manifest($team,(int)$current['id'],$version,$view);
   if($op==='recognition_prepare'){$result=$manifest;break;}
   $candidate=$view['document'];$candidate['composition']['master']['recognition']=ClubGroundWorldRecognition::import($input['result']??[],$manifest,$view);$result=$service->compose($team,$candidate);break;
  case 'visual_assets':$result=$service->visualAssets($team);break;
  case 'master_import':$result=$service->masterImport($team,$version);break;
  case 'master_prepare':$asset=$input['asset_id']??0;if(!is_int($asset)||$asset<0)throw new InvalidArgumentException('Ungültige Masterbild-ID.');$result=$service->masterPrepare($team,$version,$asset);break;
  case 'bundle_manifest':$result=$service->bundleManifest($team);break;
  case 'bundle_import':$result=$service->bundleImport($team,$version);break;
  case 'bundle_prepare':$result=$service->bundlePrepare($team,$version);break;
  case 'layout_save':$result=$service->saveLayout($team,$version,$input['document']??[]);break;
  case 'create':$result=$service->create($team,$input['document']??[]);break;
  case 'save':$result=$service->save($team,$version,$input['document']??[],(string)($input['label']??'Masterkarten-Entwurf gespeichert'));break;
  case 'checkpoint':$result=$service->checkpoint($team,$version,(string)($input['label']??''));break;
  case 'revisions':$before=$input['before_id']??0;if(!is_int($before)||$before<0)throw new InvalidArgumentException('Ungültiger Revisionscursor.');$result=$service->revisions($team,$before);break;
  case 'revision':$revision=$input['revision_id']??null;if(!is_int($revision)||$revision<1)throw new InvalidArgumentException('Ungültige Weltrevision.');$result=$service->revision($team,$revision);break;
  default:throw new InvalidArgumentException('Unbekannte Masterkarten-Aktion. Aktion nicht verfügbar.');
 }
 echo json_encode(['ok'=>true,'phase'=>2,'data'=>$result],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable $e){
 $status=in_array($e->getCode(),[403,405,409,413,503],true)?$e->getCode():(($e instanceof InvalidArgumentException||$e instanceof JsonException||$e instanceof TypeError)?400:500);
 http_response_code($status);if($status===500)error_log('Ground world Phase 1: '.$e->getMessage());
 echo json_encode(['ok'=>false,'error'=>$status===500?'Masterkarten-Speicheraktion fehlgeschlagen. Serverprotokoll prüfen.':$e->getMessage(),'phase'=>2],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}
