<?php
/** Admin-only JSON/image route, using the regular AdminCenter session and current database role. */
define('BASE_FOLDER',__DIR__.'/..');
require BASE_FOLDER.'/admin/adminglobal.inc.php';
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
try{
 if(empty($admin['r_admin'])&&empty($admin['r_demo'])){http_response_code(403);throw new RuntimeException('Administratorrechte erforderlich.');}
 if (!getConfig('campus_v3_legacy_spatial',false)) {http_response_code(410); throw new RuntimeException('Der räumliche Vereinsgelände-Editor ist deaktiviert.');}
 $service=new ClubGroundEditorService($db);
 if(!$service->ready()){http_response_code(503);throw new RuntimeException('Bitte zuerst Migration 202611090003 ausführen.');}
 if(($_GET['op']??'')==='research_asset'){if(empty($admin['r_admin'])){http_response_code(403);throw new RuntimeException('Administratorrechte erforderlich.');}header('Cross-Origin-Resource-Policy: same-origin');$a=(new ClubGroundResearchService($db))->privateAsset((int)($_GET['team_id']??0),(int)($_GET['id']??0));header('Content-Type: image/png');header("Content-Security-Policy: default-src 'none'; sandbox");header('Content-Length: '.strlen($a['content']));echo $a['content'];exit;}
 if(($_GET['op']??'')==='asset'){$a=$service->asset((int)($_GET['id']??0));header('Content-Type: image/png');header("Content-Security-Policy: default-src 'none'; sandbox");header('Content-Length: '.strlen($a['content']));echo $a['content'];exit;}
 if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);throw new RuntimeException('POST erforderlich.');}
 // PHP empties both POST and FILES when post_max_size is exceeded, including the CSRF token.
 $postLimit=ini_parse_quantity(ini_get('post_max_size'));
 if($postLimit>0&&(int)($_SERVER['CONTENT_LENGTH']??0)>$postLimit){http_response_code(413);throw new RuntimeException('Upload überschreitet post_max_size='.ini_get('post_max_size').'. PHP verwirft dann auch die Formulardaten. Dateigröße reduzieren oder PHP-Limit erhöhen.');}
 $data=strpos($_SERVER['CONTENT_TYPE']??'','application/json')===0?json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR):$_POST;
 if(!is_array($data)||empty($_SESSION['club_ground_csrf'])||!hash_equals($_SESSION['club_ground_csrf'],(string)($data['csrf']??''))){http_response_code(403);throw new RuntimeException('Formular abgelaufen. Bitte Editor neu laden.');}
 $op=(string)($data['op']??'');$reads=array('bootstrap','load','revision','revisions','validate','geo_bootstrap','geo_jobs','geo_diagnostics','auto_latest','auto_status','auto_asset_plan','arena_reference_diagnostics','research_status','research_foundation','level_read');if(!in_array($op,$reads,true)&&!empty($admin['r_demo']))throw new RuntimeException('Demo-Modus: Änderungen sind gesperrt.');
 $adminId=(int)$admin['id'];session_write_close();$id=(int)($data['site_id']??0);$version=(int)($data['version']??0);$out=array();
 if(strpos($op,'geo_')===0){$geo=new ClubGroundGeoService($db);if(!$geo->ready())throw new RuntimeException('Bitte zuerst Migration 202611100001 im AdminCenter ausführen.');}
 if(strpos($op,'auto_')===0){$auto=new ClubGroundAutoService($db);if(!$auto->ready())throw new RuntimeException('Bitte Migration 202611100003 für Generator 3.0 ausführen.');}
 if($op==='level_read'||$op==='level_save'){require_once BASE_FOLDER.'/classes/services/ClubGroundLevelPolicy.class.php';require_once BASE_FOLDER.'/classes/services/ClubGroundLevelSettings.class.php';$levels=new ClubGroundLevelSettings($db);}
 switch($op){
  case 'research_foundation':$out=(new ClubGroundResearchService($db))->foundation((int)($data['team_id']??0),(string)($data['site_key']??''));break;
  case 'research_status':$out=(new ClubGroundResearchService($db))->view((int)($data['team_id']??0));break;
  case 'research_start':$out=(new ClubGroundResearchService($db))->start((int)($data['team_id']??0),$adminId,($data['refresh']??false)===true);break;
  case 'research_pump':$out=(new ClubGroundResearchService($db))->pumpTeam((int)($data['team_id']??0));break;
  case 'research_step':$research=new ClubGroundResearchService($db);$research->step((int)($data['team_id']??0));$out=$research->view((int)($data['team_id']??0));break;
  case 'research_decide':$out=(new ClubGroundResearchService($db))->decide((int)($data['team_id']??0),(int)($data['reference_id']??0),(string)($data['object_key']??''),(string)($data['decision']??'pending'),($data['rights_confirmed']??false)===true,$adminId,(string)($data['approval_scope']??'building'));break;
  case 'research_profile':$out=(new ClubGroundResearchService($db))->profileReview((int)($data['team_id']??0),(int)($data['building_id']??0),(string)($data['feature']??''),(string)($data['value']??''),(string)($data['source_url']??''),$adminId);break;
  case 'research_curate':$out=(new ClubGroundResearchService($db))->curate((int)($data['team_id']??0),(int)($data['reference_id']??0),(array)($data['curation']??array()),$adminId);break;
  case 'research_upload':$upload=$_FILES['reference_file']??null;if(!$upload||$upload['error']!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name'])||(int)$upload['size']>8388608)throw new RuntimeException('Gültige PNG/JPG/WEBP-Datei bis 8 MB erforderlich.');$data['title']=trim((string)($data['title']??''))?:basename($upload['name']);$out=(new ClubGroundResearchService($db))->uploadReference((int)($data['team_id']??0),(string)($data['site_key']??''),$data,file_get_contents($upload['tmp_name']),$adminId);break;
  case 'research_manual':$out=(new ClubGroundResearchService($db))->manualReference((int)($data['team_id']??0),(string)($data['site_key']??''),$data,$adminId);break;
  case 'research_complete':$out=(new ClubGroundResearchService($db))->completeReview((int)($data['team_id']??0));break;
  case 'research_source':$out=(new ClubGroundResearchService($db))->sourceSave((string)($data['source_key']??''),($data['enabled']??false)===true,(int)($data['interval_seconds']??2),(string)($data['policy_url']??''));break;
  case 'arena_reference_diagnostics':$out=(new ClubGroundArenaReferenceService($db))->inspect($id);break;
  case 'arena_reference_start':$out=(new ClubGroundArenaReferenceService($db))->start($id,$version,(int)($data['budget_cents']??0),$adminId);break;
  case 'level_read':$out=$levels->read((int)($data['team_id']??0));break;
  case 'level_save':$out=$levels->save((int)($data['team_id']??0),$data['market_value_eur']??null,$data['level_override']??null,$data['thresholds']??array(),$adminId);break;
  case 'auto_start':$out=$auto->start((int)($data['team_id']??0),$adminId,true,($data['regenerate']??false)===true);$research=new ClubGroundResearchService($db);if($research->ready()){try{$research->start((int)($data['team_id']??0),$adminId);}catch(Throwable $e){$out['research_warning']='Referenzrecherche konnte nicht vorbereitet werden: '.$e->getMessage();}}break;
  case 'auto_latest':$out=$auto->latest((int)($data['team_id']??0));break;
  case 'auto_asset_plan':$out=$auto->assetPlan((int)($data['run_id']??0),(string)($data['target']??''),(int)($data['offset']??0));break;
  case 'auto_status':$out=$auto->view((int)($data['run_id']??0));break;
  case 'auto_step':$out=$auto->step((int)($data['run_id']??0));break;
  case 'auto_cancel':$out=$auto->cancel((int)($data['run_id']??0),(int)($data['team_id']??0));break;
  case 'auto_pause':$out=$auto->pause((int)($data['run_id']??0));break;
  case 'auto_enrich':$out=$auto->enrich((int)($data['run_id']??0),$adminId);break;
  case 'auto_resume':$out=$auto->resume((int)($data['run_id']??0));break;
  case 'auto_json':$out=$auto->sourceJson((int)($data['run_id']??0),(string)($data['source_key']??''),(string)($data['osm_json']??''),$adminId);break;
  case 'auto_skip':$out=$auto->skip((int)($data['run_id']??0),(string)($data['source_key']??''));break;
  case 'auto_adopt':$out=$auto->adopt((int)($data['run_id']??0),(string)($data['target']??''),$adminId);break;
  case 'geo_bootstrap':$out=$geo->bootstrap((int)($data['team_id']??0),$id);break;
  case 'geo_search':$out=$geo->search((int)($data['team_id']??0),(string)($data['query']??''));break;
  case 'geo_confirm':$out=$geo->confirm((int)($data['team_id']??0),$data['candidate']??array(),$adminId);break;
  case 'geo_enqueue':$out=array('id'=>$geo->enqueue($id,$version,$data['bounds']??array(),$data['angle']??0,(string)($data['view']??'aerial'),(string)($data['osm_json']??''),$adminId,($data['import_checked']??false)===true));break;
  case 'geo_diagnostics':$out=$geo->diagnostics();break;
  case 'geo_jobs':$out=$geo->jobs($id);break;
  case 'geo_step':$out=$geo->step((int)($data['import_id']??0),$id?:-1);break;
  case 'geo_retry':$out=$geo->retry($id,(int)($data['import_id']??0));break;
  case 'geo_decide':$out=$geo->decide($id,$version,(int)($data['import_id']??0),!empty($data['accept']),$adminId);break;
  case 'bootstrap':$out=array('teams'=>$service->teams(),'sites'=>$service->siteCatalog((int)($data['team_id']??0)),'templates'=>$service->templates(),'catalog'=>$service->catalog(),'generator'=>ClubGroundGeneratorService::status());break;
  case 'create':$out=$service->create((int)($data['team_id']??0),(string)($data['name']??''),(string)($data['kind']??'stadium'),$adminId);break;
  case 'revision':$out=$service->revisionView($id,(int)($data['revision_id']??0));break;
  case 'checkpoint':$out=$service->checkpoint($id,$version,(string)($data['label']??''),$adminId);break;
  case 'discard':$out=$service->discard($id,$version,$adminId);break;
  case 'reference':$out=$service->reference($id,$version,(int)($data['asset_id']??0),(string)($data['category']??'other'),!empty($data['remove']),$adminId);break;
  case 'decide_job':$out=$service->decideJob($id,$version,(int)($data['job_id']??0),!empty($data['accept']),$adminId);break;
  case 'revisions':$out=$service->revisions($id,(int)($data['before_id']??0));break;
  case 'load':$s=$service->site($id);$geoState=new ClubGroundGeoService($db);$out=array('geo_import'=>$geoState->ready()?$geoState->importEligibility($s):null,'site'=>$s,'assets'=>$service->assets($s['team_id']),'revisions'=>$service->revisions($id),'jobs'=>$service->jobs($id));break;
  case 'validate':$out=$service->validateDraft($id,$data['scene']??array(),array_key_exists('version',$data)?(int)$data['version']:null,isset($data['expected_site_id'])?(int)$data['expected_site_id']:null,isset($data['expected_team_id'])?(int)$data['expected_team_id']:null);break;
  case 'seed_legacy':$out=$service->seedLegacy($id,$version,$adminId);break;
  case 'save':$out=$service->save($id,$version,$data['scene']??array(),$adminId,(string)($data['label']??'Entwurf gespeichert'));break;
  case 'publish':$out=$service->publish($id,$version,$adminId,isset($data['expected_site_id'])?(int)$data['expected_site_id']:null,isset($data['expected_team_id'])?(int)$data['expected_team_id']:null);break;
  case 'restore':$out=$service->restore($id,$version,(int)($data['revision_id']??0),$adminId);break;
  case 'active':$out=$service->active($id,$version,!empty($data['active']));break;
  case 'duplicate':$out=$service->duplicate($id,(int)($data['team_id']??0),$adminId);break;
  case 'upload':
   $s=$service->site($id);$f=$_FILES['image']??null;
   $uploadErrors=array(UPLOAD_ERR_INI_SIZE=>'Datei überschreitet upload_max_filesize='.ini_get('upload_max_filesize'),UPLOAD_ERR_FORM_SIZE=>'Datei überschreitet das Formularlimit',UPLOAD_ERR_PARTIAL=>'Datei nur teilweise übertragen',UPLOAD_ERR_NO_FILE=>'Keine Datei übertragen',UPLOAD_ERR_NO_TMP_DIR=>'PHP-Temporärverzeichnis fehlt',UPLOAD_ERR_CANT_WRITE=>'PHP kann die temporäre Upload-Datei nicht schreiben; Temp-Verzeichnis und Schreibrechte prüfen',UPLOAD_ERR_EXTENSION=>'Eine PHP-Erweiterung hat den Upload abgebrochen');
   if(!$f)throw new RuntimeException('Keine Bilddatei empfangen. PHP: upload_max_filesize='.ini_get('upload_max_filesize').', post_max_size='.ini_get('post_max_size').'.');
   if((int)$f['error']!==UPLOAD_ERR_OK)throw new RuntimeException('PNG-Upload fehlgeschlagen: '.($uploadErrors[(int)$f['error']]??'Unbekannter PHP-Uploadfehler').'.');
   if(!is_uploaded_file($f['tmp_name']))throw new RuntimeException('Temporäre Upload-Datei nicht verfügbar.');
   $content=file_get_contents($f['tmp_name']);if($content===false)throw new RuntimeException('Temporäre Upload-Datei konnte nicht gelesen werden.');
   $assetId=$service->importPng($s['team_id'],(string)($data['name']??$f['name']),(string)($data['kind']??'image'),$content,$adminId);$out=array('asset_id'=>$assetId,'asset_url'=>'club-ground-api.php?op=asset&id='.$assetId,'assets'=>$service->assets($s['team_id']));break;
  case 'template_save':$out=array('template_id'=>$service->templateSave($id,(string)($data['name']??''),!empty($data['global']),$adminId),'templates'=>$service->templates());break;
  case 'template_load':$out=$service->templateLoad($id,$version,(int)($data['template_id']??0),$adminId);break;
  case 'prepare_job':$out=array('job_id'=>$service->prepareGeneration($id,$version,(string)($data['kind']??'scene'),(string)($data['target_id']??''),(string)($data['prompt']??''),$data['reference_ids']??array(),(int)($data['budget_cents']??0),$adminId),'jobs'=>$service->jobs($id));break;
  case 'queue_job':$out=ClubGroundGeneratorService::queue($db,(int)($data['job_id']??0),$adminId);break;
  default:throw new RuntimeException('Unbekannte Editoraktion.');
 }
 header('Content-Type: application/json; charset=utf-8');echo json_encode(array('ok'=>true,'data'=>$out),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){if(http_response_code()<400)http_response_code(400);header('Content-Type: application/json; charset=utf-8');$message=$e instanceof TypeError?'Ungültige Editor-Anfragedaten.':($e instanceof mysqli_sql_exception?'Datenbankaktion fehlgeschlagen. Migration und Datenbankprotokoll prüfen.':$e->getMessage());echo json_encode(array('ok'=>false,'error'=>$message),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
