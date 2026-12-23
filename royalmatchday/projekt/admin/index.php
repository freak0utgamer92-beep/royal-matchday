<?php

/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

define('BASE_FOLDER', __DIR__ .'/..');

$editorBuffer = null;
if (($_GET['site'] ?? null) === 'public-website'
    && (isset($_GET['preview_image']) || isset($_GET['preview_video']) || isset($_GET['editor_upload']) || isset($_GET['editor_paste']) || isset($_GET['editor_autosave']) || isset($_GET['transfer_export']))) {
    $editorBuffer = ob_get_level();
    ob_start();
}
$clearEditorBuffer = static function () use ($editorBuffer): void {
    if ($editorBuffer===null) return;
    while (ob_get_level()>$editorBuffer) ob_end_clean();
};

include(BASE_FOLDER . '/admin/adminglobal.inc.php');

function isGeneratorOnlyAdmin(array $admin) {
	if (empty($admin['r_teamsgenerator']) && empty($admin['r_playersgenerator'])) {
		return false;
	}
	foreach ($admin as $key => $value) {
		if (strpos((string) $key, 'r_') === 0
				&& $key !== 'r_teamsgenerator' && $key !== 'r_playersgenerator'
				&& (string) $value === '1') {
			return false;
		}
	}
	return true;
}

$generatorOnlyAdmin = isGeneratorOnlyAdmin($admin);
if ($generatorOnlyAdmin) {
	$allowedGeneratorSites = array();
	if (!empty($admin['r_teamsgenerator'])) $allowedGeneratorSites[] = 'teamsgenerator';
	if (!empty($admin['r_playersgenerator'])) $allowedGeneratorSites[] = 'playersgenerator';
	if ($site === '' || $site === 'home') {
		$site = reset($allowedGeneratorSites);
	} elseif (!in_array((string) $site, $allowedGeneratorSites, true)) {
		header('Location: index.php?site=' . rawurlencode((string) reset($allowedGeneratorSites)));
		exit;
	}
}

function adminQuickEsc($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function adminPreviewSecret() {
	$file = BASE_FOLDER . '/admin/config/admin-preview-secret.inc.php';
	if (is_file($file)) {
		$secret = include($file);
		if (is_string($secret) && strlen($secret) >= 32) {
			return $secret;
		}
	}

	$secret = bin2hex(random_bytes(32));
	$content = "<?php\nreturn '" . addslashes($secret) . "';\n";
	@file_put_contents($file, $content, LOCK_EX);
	return $secret;
}

function adminPreviewToken($adminId) {
	$ts = time();
	$secret = adminPreviewSecret();
	$sig = hash_hmac('sha256', $adminId . ':' . $ts . ':' . session_id(), $secret);
	return $ts . ':' . $adminId . ':' . $sig;
}

function adminFavoriteFile($adminId) {
	return BASE_FOLDER . '/admin/config/admin-favorites-' . (int) $adminId . '.json';
}

function adminLoadFavorites($adminId) {
	$file = adminFavoriteFile($adminId);
	if (!is_file($file)) return array();
	$data = json_decode((string) @file_get_contents($file), true);
	return is_array($data) ? $data : array();
}

function adminSaveFavorites($adminId, array $favorites) {
	$favorites = array_slice(array_values($favorites), 0, 100);
	if(file_put_contents(adminFavoriteFile($adminId), json_encode($favorites, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX)===false)throw new RuntimeException('Favoriten konnten nicht gespeichert werden.');
}


require_once __DIR__.'/includes/admincenter-workspace.php';
if(empty($site))$site='home';
$acCatalog=AdminCenterWorkspace::catalog($adminpage);
$acEntity=(string)($_REQUEST['entity']??'');
$acAllowed=preg_match('/^[a-z0-9_-]+$/i',(string)$site)&&AdminCenterWorkspace::canRoute($acCatalog,$admin,$site,$acEntity);
$acPage=AdminCenterWorkspace::find($acCatalog,$site,$acEntity);
$page=$acPage?:array('permissionrole'=>'r_admin');
$acVisible=AdminCenterWorkspace::visible($acCatalog,$admin);
$acId=(int)$_SESSION['userid'];$adminFavorites=adminLoadFavorites($acId);
$adminFavorites=array_values(array_filter($adminFavorites,function($key)use($acVisible){return isset($acVisible[$key]);}));
$acPrefs=AdminCenterWorkspace::preferences($acId);
$acAreas=AdminCenterWorkspace::areas($acVisible);
$acHubs=AdminCenterWorkspace::hubs($acVisible);
$acArea=is_string($_GET['area']??null)?$_GET['area']:'';
$acCurrentArea=$site==='admin-area'?$acArea:($acAllowed?($acPage['category']??''):'');
$acHubId=$site==='admin-area'?(is_string($_GET['hub']??null)?$_GET['hub']:''):($acAllowed?($acPage['hub']??''):'');
$acHub=$acHubs[$acHubId]??null;
if ($acHub && $acHub['category']!==$acCurrentArea) $acHub=null;
if ($site==='admin-area' && $acHubId!=='' && !$acHub) $acAllowed=false;
$acSection=$acHub['sectionId']??($acAllowed?($acPage['sectionId']??''):'');
$acAreaMeta=AdminCenterWorkspace::categories();
$acSearchAreas=array();
foreach ($acAreas as $area=>$sections) {
 $areaUrl='index.php?site=admin-area&area='.$area;
 $acSearchAreas[]=array('title'=>$acAreaMeta[$area][0],'description'=>$acAreaMeta[$area][2],'url'=>$areaUrl);
 foreach ($sections as $id=>$section) {
  $acSearchAreas[]=array('title'=>$section['title'],'areaTitle'=>$acAreaMeta[$area][0],'url'=>$areaUrl.'#fachbereich-'.$id);
 }
}
foreach ($acHubs as $hub) {
 $acSearchAreas[]=array_diff_key($hub,array('tabs'=>true));
}
$acRecent=$_SESSION['admincenter_recent'][$acId]??array();
if($acAllowed && $_SERVER['REQUEST_METHOD']==='GET' && isset($acVisible[$acPage['key']??'']) && $site!=='home'){
 $currentKey=$acPage['key'];
 $acRecent=array_slice(array_values(array_unique(array_merge(array($currentKey),$acRecent))),0,16);
 $_SESSION['admincenter_recent'][$acId]=$acRecent;
}
$acRecent=array_values(array_intersect($acRecent,array_keys($acVisible)));
$acBrandLogo='../img/royal-matchday-logo.png';

if(empty($_SESSION['admincenter_csrf']))$_SESSION['admincenter_csrf']=bin2hex(random_bytes(24));
$acCsrf=$_SESSION['admincenter_csrf'];
if ($site==='manage' && in_array($acEntity,['match','youthmatch'],true)
    && (in_array($action,['save','delete'],true) || isset($_POST['match_view_action']))
    && (!$acAllowed || $_SERVER['REQUEST_METHOD']!=='POST' || !AdminCenterWorkspace::actionConfirmed($acCsrf))) {
    http_response_code(403);
    echo '<p role="alert">Die Spielverwaltungsaktion konnte nicht bestätigt werden.</p>';
    exit;
}
if ($site==='manage' && in_array($acEntity,['match','youthmatch'],true) && isset($_GET['match_csv'])) {
    if (!$acAllowed || !empty($admin['r_demo']) || $_SERVER['REQUEST_METHOD']!=='GET'
        || !in_array($_GET['match_csv'],['page','filtered'],true)) {
        http_response_code(403);
        exit;
    }
    require_once __DIR__.'/includes/admin-match-overview.php';
    (new AdminMatchOverview($db,$acEntity==='youthmatch',$_GET))->export($_GET['match_csv']==='filtered');
    exit;
}
if ($site==='teamsgenerator' && (isset($_GET['club_player_csv']) || isset($_POST['player_world_reset']))) {
    if (!$acAllowed || empty($admin['r_admin']) || !empty($admin['r_demo'])) {
        http_response_code(403);
        exit;
    }
    if (isset($_GET['club_player_csv'])) {
        $club=filter_input(INPUT_GET,'club_player_csv',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($_SERVER['REQUEST_METHOD']!=='GET' || !$club) {
            http_response_code(400);
            exit('Bitte einen gültigen Verein auswählen.');
        }
        $file=fopen('php://temp','w+b');
        try {
            PlayerAdminToolsService::writeClubCsv($db,$club,$file);
            rewind($file);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="rmd-kader-'.$club.'-'.date('Y-m-d').'.csv"');
            header('Cache-Control: private, no-store');
            fpassthru($file);
        } catch (DomainException $e) {
            http_response_code(404);
            echo 'Der Verein wurde nicht gefunden.';
        } catch (Throwable $e) {
            error_log('Spielerexport: '.$e);
            http_response_code(500);
            echo 'Der Kaderexport konnte nicht erstellt werden.';
        } finally {
            fclose($file);
        }
        exit;
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !is_string($_POST['admincenter_csrf']??null)
        || !hash_equals($acCsrf,$_POST['admincenter_csrf'])) {
        http_response_code(403);
        exit;
    }
    $action=$_POST['player_world_reset'];
    if (($_POST['player_world_confirm']??'')!=='1' || !is_string($action) || !isset(PlayerAdminToolsService::RESET_LABELS[$action])) {
        $_SESSION['rmd_player_tools_notice']=['danger','Bitte die Aktion für die gesamte Spielwelt bestätigen.'];
    } else {
        try {
            $counts=PlayerAdminToolsService::reset($db,$action,$acId,(string)($admin['name']??''));
            $_SESSION['rmd_player_tools_notice']=['success',sprintf('%d Spieler im Herrenbereich und %d Jugendspieler aktualisiert.',$counts['spieler'],$counts['youthplayer'])];
        } catch (Throwable $e) {
            error_log('Spieler-Sammelaktion: '.$e);
            $_SESSION['rmd_player_tools_notice']=['danger','Die Spieler-Sammelaktion konnte nicht gespeichert werden.'];
        }
    }
    header('Location: index.php?site=teamsgenerator#tg-tab-tools',true,303);
    exit;
}
if ($site === 'support-tickets-admin' && $acAllowed && (isset($_GET['file']) || isset($_GET['legacy_message']))) {
    $tid = (int)($_GET['tid'] ?? 0);
    $ticket = $tid > 0 ? SupportTicketDataService::getTicketRow($db,$tid) : null;
    $contact = $ticket && (int)$ticket['user_id'] === 0 ? SupportHelpService::contact($db,$tid) : null;
    $access = $admin;
    $access['id'] = $acId;
    if ($ticket && !empty($admin['r_admin']) && empty($admin['r_demo'])
        && ((int)$ticket['user_id'] > 0 || $contact) && (!SupportHelpService::sensitive($contact) || SupportHelpService::legalAccess($access))) {
        if (isset($_GET['legacy_message'])) SupportHelpService::downloadLegacy($db,$ticket,(int)$_GET['legacy_message'],true);
        SupportHelpService::download($db,$tid,(int)($_GET['file'] ?? 0),true);
    }
    http_response_code(404);
    exit;
}
if (isset($_GET['ac_control_status'])) {
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store');
 echo json_encode(AdminCenterWorkspace::controlStatus($db, $acCatalog, $admin, false), JSON_INVALID_UTF8_SUBSTITUTE);
 exit;
}
if(isset($_GET['ac_action'])){
 header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
 try{
  if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals($acCsrf,(string)($_POST['csrf']??''))){http_response_code(403);throw new RuntimeException('Ungültige Formularbestätigung.');}
  if($_GET['ac_action']==='favorite'){
   $key=(string)($_POST['key']??'');if(!isset($acVisible[$key]))throw new RuntimeException('Diese Seite ist nicht freigegeben.');
   if(in_array($key,$adminFavorites,true))$adminFavorites=array_values(array_diff($adminFavorites,array($key)));else $adminFavorites[]=$key;
   adminSaveFavorites($acId,$adminFavorites);echo json_encode(array('ok'=>true,'favorites'=>$adminFavorites));
  }elseif($_GET['ac_action']==='preferences'){
   $data=json_decode((string)($_POST['payload']??'{}'),true);if(!is_array($data))throw new RuntimeException('Ungültiges Layout.');
   foreach(array('collapsed','open','dashboard','widgets','entryLimit','refresh','settingFavorites','tableViews') as $k)if(array_key_exists($k,$data))$acPrefs[$k]=$data[$k];
   $acPrefs['entryLimit']=max(3,min(12,(int)($acPrefs['entryLimit']??5)));$acPrefs['refresh']=max(0,min(300,(int)($acPrefs['refresh']??0)));
   if(strlen(json_encode($acPrefs))>100000)throw new RuntimeException('Layout ist zu groß.');AdminCenterWorkspace::savePreferences($acId,$acPrefs);echo json_encode(array('ok'=>true));
  }else{http_response_code(400);echo json_encode(array('error'=>'Unbekannte Aktion.'));}
 }catch(Throwable $e){if(http_response_code()<400)http_response_code(400);echo json_encode(array('error'=>$e->getMessage()),JSON_UNESCAPED_UNICODE);}exit;
}
if (isset($_GET['ac_records'])) {
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store');
 $term=is_string($_GET['ac_records'])?trim($_GET['ac_records']):'';
 $matches=strlen($term)>=3&&strlen($term)<=100 ? AdminCenterWorkspace::recordSearch($db,$acCatalog,$admin,$term) : array();
 echo json_encode($matches,JSON_INVALID_UTF8_SUBSTITUTE);
 exit;
}
if(!$acAllowed)http_response_code(403);
if($site==='all_settings'&&$_SERVER['REQUEST_METHOD']==='POST'&&!hash_equals($acCsrf,(string)($_POST['admincenter_csrf']??'')))http_response_code(403);
if($site==='ai-asset-generator'&&isset($_REQUEST['ajax'])&&$acAllowed){include __DIR__.'/pages/ai-asset-generator-ajax.php';exit;}
if($site==='rmd-simulation-lab'&&isset($_GET['lab_ajax'])&&$acAllowed){include __DIR__.'/pages/rmd-simulation-lab-ajax.php';exit;}
if($site==='fmtv' && isset($_GET['award_studio']) && $acAllowed){
    include __DIR__.'/pages/fmtv-award-studio-ajax.php';
    exit;
}
if ($site==='fmtv' && ($_GET['foto_upload']??null)==='1' && $acAllowed) {
    include __DIR__.'/pages/fmtv-award-portrait-upload.php';
    exit;
}
$acSettings=array();if(!empty($admin['r_admin'])||!empty($admin['r_demo'])){
 $cache=ConfigCacheRuntimeLoader::load(CONFIGCACHE_SETTINGS,array('setting'),array('setting'=>array()));
 $acSettings=AdminCenterWorkspace::settingIndex($cache['setting'],$msg);
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin'])
    && in_array($_GET['preview_presentation']??null,['home','features','roadmap'],true)) {
    $clearEditorBuffer();
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    $presentationPreview=true;
    $publicRoute='public-'.$_GET['preview_presentation'];
    $pageId=$publicRoute;
    require BASE_FOLDER.'/content/public-website.php';
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && isset($_GET['preview_video'])) {
    $clearEditorBuffer();
    PublicWebsiteVideo::serve(new PublicWebsiteService($db,$website),max(0,(int)$_GET['preview_video']),true);
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && isset($_GET['preview_image'])) {
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    $mediaService = new PublicWebsiteService($db,$website);
    $mediaId = max(0,(int) $_GET['preview_image']);
    $bytes = $mediaId && $mediaService->ready()
        ? ($mediaService->rows('SELECT image FROM public_site_media WHERE id='.$mediaId)[0]['image'] ?? '') : '';
    $clearEditorBuffer();
    if ($bytes==='') {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/webp');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && (isset($_GET['editor_upload']) || isset($_GET['editor_paste']))) {
    $clearEditorBuffer();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $required = $_SESSION['public_website_token'] ?? null;
        $submitted = $_POST['public_website_token'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !empty($admin['r_demo']) || !is_string($required)
            || !is_string($submitted) || !hash_equals($required,$submitted)) {
            http_response_code(403);
            throw new RuntimeException('Das Formular ist abgelaufen.');
        }
        $portal = new PublicWebsiteService($db,$website);
        if (isset($_GET['editor_paste'])) {
            $html = $_POST['html'] ?? '';
            if (!is_string($html) || strlen($html)>1000000) throw new InvalidArgumentException('Der kopierte Inhalt ist zu groß.');
            $root = rtrim((string) getConfig('context_root'),'/').'/';
            $previewImage = static function ($path) use ($root) {
                if ($video = PublicWebsiteVideo::previewPath($path)) return $video;
                if (preg_match('/^\?page=public-media&id=([1-9][0-9]*)$/D',$path,$match)) return '?site=public-website&preview_image='.$match[1];
                return $root.$path;
            };
            $cleaned = PublicWebsiteService::cleanHtml($html,$previewImage,true);
            if (strlen($cleaned)>PublicWebsiteService::MAX_POST_BODY_BYTES) throw new InvalidArgumentException('Der kopierte Inhalt ist zu groß.');
            echo json_encode(['html'=>$cleaned],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        } elseif (isset($_FILES['video'])) {
            $id = PublicWebsiteVideo::upload($portal,$_FILES['video']);
            echo json_encode(['id'=>$id,'path'=>PublicWebsiteVideo::reference($id)],JSON_THROW_ON_ERROR);
        } else {
            $id = $portal->upload($_FILES['image'] ?? [],'Titelbilder',false);
            echo json_encode(['id'=>$id,'path'=>'?page=public-media&id='.$id],JSON_THROW_ON_ERROR);
        }
    } catch (Throwable $e) {
        if (http_response_code()!==403) http_response_code(422);
        echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : (isset($_GET['editor_paste']) ? 'Der kopierte Inhalt konnte nicht übernommen werden.' : 'Der Upload konnte nicht abgeschlossen werden.')]);
    }
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && isset($_GET['editor_autosave'])) {
    $clearEditorBuffer();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $portal = new PublicWebsiteService($db,$website);
        $token = $_POST['public_website_token'] ?? null;
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !empty($admin['r_demo']) || !is_string($token)
            || !hash_equals($_SESSION['public_website_token'] ?? '',$token) || !$portal->tableExists('public_site_autosaves')) {
            http_response_code(403);
            throw new RuntimeException('Autospeicherung nicht verfügbar.');
        }
        $id = max(0,(int) ($_POST['id'] ?? 0));
        $editor = (int) $_SESSION['userid'];
        if (($_POST['operation'] ?? '')==='read') {
            $row = $portal->rows("SELECT saved_at,payload FROM public_site_autosaves WHERE editor_id=".$editor." AND post_id=".$id)[0] ?? null;
            if (!$row) echo 'null';
            else {
                $data = json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
                $root = rtrim((string)getConfig('context_root'),'/').'/';
                $data['body'] = PublicWebsiteService::cleanHtml((string) ($data['body'] ?? ''),static function ($path) use ($root) {
                    if ($video = PublicWebsiteVideo::previewPath($path)) return $video;
                    if (preg_match('/^\\?page=public-media&id=([1-9][0-9]*)$/D',$path,$m)) return '?site=public-website&preview_image='.$m[1];
                    return $root.$path;
                });
                echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            }
        } else {
            $fields = ['title','slug','slug_auto','author','summary','cover','forum_url','category','visibility','publish_at','featured','body'];
            $data = [];
            foreach ($fields as $key) {
                $input = (string) ($_POST[$key] ?? '');
                if ($key==='body' && strlen($input)>PublicWebsiteService::MAX_POST_BODY_BYTES) {
                    throw new InvalidArgumentException('Der Beitrag ist zu lang für die Autosicherung.');
                }
                $data[$key] = $key==='body' ? PublicWebsiteService::cleanHtml($input) : mb_substr($input,0,500);
            }
            $published = (int) ($_POST['published_at_edit'] ?? 0);
            if ($id && $published>0) {
                $current = $portal->rows("SELECT publish_at FROM public_site_posts WHERE id=".$id)[0] ?? [];
                if ((int) ($current['publish_at'] ?? 0)!==$published) throw new RuntimeException('Dieser Beitrag wurde in einem anderen Fenster geändert.');
            }
            $json = json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            $now = time();
            $portal->execute("INSERT INTO public_site_autosaves (editor_id,post_id,saved_at,payload) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE saved_at=?,payload=?",[$editor,$id,$now,$json,$now,$json]);
            echo '{"saved":true}';
        }
    } catch (Throwable $e) {
        if (http_response_code()!==403) http_response_code(422);
        echo '{"saved":false}';
    }
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && isset($_GET['subscriber_export'])) {
    $bit = (int) ($_POST['topic'] ?? 0);
    $token = $_POST['public_website_token'] ?? null;
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !empty($admin['r_demo']) || !in_array($bit,[1,2,4],true)
        || !is_string($token) || !hash_equals($_SESSION['public_website_token'] ?? '',$token)) {
        http_response_code(403);
        exit;
    }
    $portal = new PublicWebsiteService($db,$website);
    if (!$portal->tableExists('public_site_subscribers')) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="interessenten-thema-'.$bit.'.txt"');
    header('Cache-Control: private, no-store');
    foreach ($portal->rows('SELECT email FROM public_site_subscribers WHERE confirmed_at>0 AND (topics & '.$bit.')>0 ORDER BY email') as $subscriber) {
        echo $subscriber['email'],"\n";
    }
    exit;
}
if ($acAllowed && $site==='public-website' && !empty($admin['r_admin']) && isset($_GET['transfer_export'])) {
    $token = $_POST['public_website_token'] ?? null;
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !empty($admin['r_demo']) || !is_string($token)
        || !hash_equals($_SESSION['public_website_token'] ?? '',$token)) {
        http_response_code(403);
        exit;
    }
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteTransfer.class.php';
    $archive = PublicWebsiteTransfer::export(new PublicWebsiteService($db,$website));
    $clearEditorBuffer();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="royal-media-projektneuigkeiten-'.date('Y-m-d').'.zip"');
    header('Content-Length: '.filesize($archive));
    header('Cache-Control: private, no-store');
    readfile($archive);
    unlink($archive);
    exit;
}
if ($site==='rmd-test-season-center' && isset($_GET['testworld_batch'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    if (!$acAllowed || empty($admin['r_admin']) || !empty($admin['r_demo']) || $_SERVER['REQUEST_METHOD']!=='POST'
        || !AdminCenterWorkspace::actionConfirmed($_SESSION['admincenter_csrf'])) {
        http_response_code(403);
        echo json_encode(['error'=>'Diese Aktion ist nicht freigegeben.']);
        exit;
    }
    $runId=max(0,(int)($_POST['run']??0));
    $adminId=(int)$admin['id'];
    $resume=($_POST['resume']??'')==='1';
    session_write_close();
    try {
        $result=null;
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$runId,$adminId,$resume,&$result) {
            $id=$runId?:RmdTestWorldService::queueQuick($db,$adminId);
            $result=$id?RmdTestWorldService::quickStep($db,$id,$resume):['id'=>0,'state'=>'done','processed'=>0,'total'=>0,'skipped'=>0];
        });
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch (DomainException $error) {
        http_response_code(409);
        echo json_encode(['error'=>$error->getMessage()]);
    } catch (Throwable $error) {
        error_log('RMD Testwelt-Schnelllauf: '.$error->getMessage());
        http_response_code(500);
        echo json_encode(['error'=>'Das Paket konnte nicht verarbeitet werden. Der gespeicherte Auftrag kann fortgesetzt werden.']);
    }
    exit;
}
$includeFile=__DIR__.'/pages/'.$site.'.php';
if ($site==='database-migrations' && $acAllowed && $_SERVER['REQUEST_METHOD']==='POST') {
    $migrationRedirect=true;
    include $includeFile;
    header('Location: index.php?site=database-migrations#rmd-migrations',true,303);
    exit;
}
$publicWebsiteAdminHtml = null;
if ($site === 'public-website' && $acAllowed) {
    ob_start();
    try {
        include $includeFile;
    } catch (Throwable $e) {
        echo createErrorMessage('Die Website-Verwaltung konnte nicht geladen werden',acEsc($e->getMessage()),true);
    } finally {
        $publicWebsiteAdminHtml = ob_get_clean();
    }
}
// Keep headers writable until the protected forms have validated their requests.
if (in_array($site,array(
 'fix-cup-matches','cup-match-diagnostics','season-complete','youth-league-generator',
 'youth-league-membership-bulk','youth-league-rebuild','youth-match-diagnostics',
 'youth-scout-bulk-import','sponsor-bulk-import','referee-bulk-import','liveticker-ai-generator','rmd-test-season-center','job-scheduler',
),true)) ob_start();
?>
<!DOCTYPE html>
<html lang="<?= $i18n->getCurrentLanguage() ?>">
	<head>
		<title><?= htmlspecialchars(getConfig('projectname'),ENT_QUOTES,'UTF-8') ?> · AdminCenter <?=AdminCenterWorkspace::VERSION?></title>
		<link href="css/fontawesome.css" rel="stylesheet" />
		<link href="css/custom.css" rel="stylesheet" >
		<link href="bootstrap/css/bootstrap.min-new.css" rel="stylesheet" media="screen">
		<link href="bootstrap-datepicker/css/datepicker.css" rel="stylesheet">
		<link href="bootstrap-timepicker/css/bootstrap-timepicker.min.css" rel="stylesheet" >
		<link href="select2/select2.css" rel="stylesheet"/>
		<link href="markitup/skins/simple/style.css" rel="stylesheet" />
		<link href="markitup/sets/ws/style.css" rel="stylesheet" />
		<link href="bootstrap/bootstrap-tag.css" rel="stylesheet" >
		<?php if ($site === 'all_settings'): ?>
			<link href="css/settings-hub.css?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/css/settings-hub.css')); ?>" rel="stylesheet">
		<?php endif; ?>
		<?php if ($site === 'ai-asset-generator'): ?>
			<link href="css/ai-asset-generator.css?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/css/ai-asset-generator.css')); ?>" rel="stylesheet">
		<?php endif; ?>
		<link href="../css/shared-form-controls.css?v=<?php echo (int) @filemtime(__DIR__ . '/../css/shared-form-controls.css'); ?>" rel="stylesheet">
		<script defer src="../js/money-input-format.js?v=<?php echo (int) @filemtime(__DIR__ . '/../js/money-input-format.js'); ?>"></script>
		<script defer src="../js/legacy-text-contrast.js?v=<?php echo (int) @filemtime(__DIR__ . '/../js/legacy-text-contrast.js'); ?>"></script>
		<link href="css/admin-form-tabs.css?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/css/admin-form-tabs.css')); ?>" rel="stylesheet">
		<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><link rel="stylesheet" href="css/admincenter-2.css?v=<?= (int)filemtime(__DIR__ . '/css/admincenter-2.css') ?>"><link rel="stylesheet" href="css/admincenter-3.css?v=<?= (int)filemtime(__DIR__ . '/css/admincenter-3.css') ?>">
        <?php if ($site === 'rmd-spotlight'): ?><link rel="stylesheet" href="css/rmd-spotlight-admin.css?v=<?= (int)filemtime(__DIR__ . '/css/rmd-spotlight-admin.css') ?>"><?php endif ?>
        <?php if ($site === 'public-website'): ?><link rel="stylesheet" href="css/public-website-admin.css?v=<?= (int)filemtime(__DIR__ . '/css/public-website-admin.css') ?>"><?php endif ?>
		<link rel="stylesheet" href="css/admin-design.css?v=<?= (int)filemtime(__DIR__ . '/css/admin-design.css') ?>">

		<link rel="shortcut icon" type="image/x-icon" href="<?=acEsc(getConfig('project_favicon','') ?: '../favicon.ico')?>" />
	</head>
<body class="ac-body" data-admin-id="<?= $acId ?>" data-site="<?=acEsc($site)?>">
<?php include __DIR__.'/includes/admincenter-shell.php'; ?>
<main id="ac-main" class="ac-main" tabindex="-1">
<nav class="ac-page-path" aria-label="Brotkrumennavigation">
 <a href="index.php">AdminCenter</a>
 <?php $areaUrl='index.php?site=admin-area&area='.rawurlencode($acCurrentArea); ?>
 <?php if(isset($acAreas[$acCurrentArea])): ?>
 <span aria-hidden="true">›</span><a href="<?=acEsc($areaUrl)?>" <?=$site==='admin-area'&&!$acHub?'aria-current="page"':''?>><?=acEsc($acAreaMeta[$acCurrentArea][0])?></a>
 <?php endif; ?>
 <?php if(isset($acAreas[$acCurrentArea][$acSection]) && $acAreas[$acCurrentArea][$acSection]['title']!==($acHub['title']??'')): ?>
 <span aria-hidden="true">›</span><a href="<?=acEsc($areaUrl.'#fachbereich-'.$acSection)?>"><?=acEsc($acAreas[$acCurrentArea][$acSection]['title'])?></a>
 <?php endif; ?>
 <?php if($acHub && $site!=='admin-area'): ?>
 <span aria-hidden="true">›</span><a href="<?=acEsc($acHub['url'])?>"><?=acEsc($acHub['title'])?></a>
 <?php endif; ?>
 <?php if($acHub || $site!=='admin-area'||!isset($acAreas[$acCurrentArea])): ?>
 <span aria-hidden="true">›</span><span aria-current="page"><?=acEsc($acAllowed?($site==='admin-area'?($acHub['title']??'Verwaltungsbereiche'):($acPage['tabTitle']??$acPage['title']??'Verwaltung')):'Zugriff verweigert')?></span>
 <?php endif; ?>
</nav>
<div class="ac-native-content<?= $site === 'public-website' ? ' ac-public-website' : '' ?>">
<div id="ajaxSpinner" style="display:none" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Wird geladen</div>
<?php if ($acAllowed && $site==='home' && !empty($admin['r_admin']) && empty($admin['r_demo'])):
    $portraitDeadlines=FmtvAwardPortrait::deadlines($db);
    $photoNominations=FmtvAwardPortrait::releasedNominees($db,true);
    if ($portraitDeadlines || $photoNominations): ?>
 <div class="alert alert-info">
  <a href="?site=fmtv#fmtv-award-portraits">Award-Fotos vorbereiten</a>
  <?php if ($portraitDeadlines): ?>
  · Nächster Sendetermin am <?=date('d.m.Y, H:i',(int)$portraitDeadlines[0]['scheduled_at'])?> Uhr.
  <?php endif; ?>
  <?php if ($photoNominations): ?>
  · <a href="?site=fmtv&amp;foto_nominierte=1&amp;foto_fehlt=1#fmtv-award-portraits">Freigegebene Nominierte ohne Award-Foto prüfen</a>
  <?php endif; ?>
 </div>
<?php endif; endif; ?>
<?php if ($acAllowed && !in_array($site, ['home','rmd-module-help'], true) && !empty($acPage['key'])): ?>
 <details class="ac-module-help">
  <summary><span aria-hidden="true"><?=acIcon('info')?></span> Modulhilfe</summary>
  <?php if (!empty($acPage['description'])): ?><p><?=acEsc($acPage['description'])?></p><?php endif; ?>
  <p><a href="?site=rmd-module-help&amp;module=<?=rawurlencode($acPage['key'])?>">Anleitung und Ansprechpartner öffnen</a></p>
  <?php if (($acPage['id'] ?? '') === 'youthmatch'): ?>
   <p>Über „Jugendspiel manuell ansetzen“ das Formular öffnen. Für ein anstehendes Spiel Termin, Heim- und Gastverein festlegen und „Berechnet“ deaktiviert lassen. Ligazuordnung und Spieltag nur für Ligaspiele setzen.</p>
  <?php endif; ?>
 </details>
<?php endif; ?>
<?php if(!$acAllowed):?><div class="alert alert-danger"><h1>Zugriff verweigert</h1><p>Für diesen Verwaltungsbereich fehlt die Berechtigung.</p></div>
<?php elseif($publicWebsiteAdminHtml!==null): echo $publicWebsiteAdminHtml; ?>
<?php elseif(is_file($includeFile)): try{if($acHub)include __DIR__.'/includes/admincenter-hub.php';if($site!=='admin-area'||$acHubId==='')include $includeFile;}catch(Throwable $e){echo createErrorMessage('Die Seite konnte nicht geladen werden',acEsc($e->getMessage()),true);} ?>
<?php else: echo createErrorMessage('Seite nicht verfügbar','Dieser Verwaltungsbereich wurde nicht gefunden.',true);endif;?>
</div>
<?php $footerRoot=rtrim((string)getConfig('context_root'),'/').'/'; ?>
<footer class="ac-footer">
 <div class="ac-footer-brand"><?php if($acBrandLogo!==''): ?><img src="<?=acEsc($acBrandLogo)?>" alt=""><?php endif; ?><strong><?=acEsc(getConfig('projectname'))?></strong><small>AdminCenter <?=AdminCenterWorkspace::VERSION?></small></div>
 <nav aria-label="Website und Hilfe">
  <a href="<?=acEsc($footerRoot.'?page=public-home')?>">Projektwebsite</a>
  <a href="<?=acEsc($footerRoot.'?page=game-guide')?>">Spielanleitung</a>
  <a href="<?=acEsc($footerRoot.'?page=help-center')?>">Support</a>
  <a href="<?=acEsc($footerRoot.'?page=imprint')?>">Impressum</a>
  <?php if(getConfig('privacypolicy_url','')): ?><a href="<?=acEsc(getConfig('privacypolicy_url'))?>">Datenschutz</a><?php endif; ?>
  <a href="<?=acEsc($footerRoot.'?page=termsandconditions')?>">Nutzungsbedingungen</a>
 </nav>
 <span>© <?=date('Y')?> <?=acEsc(getConfig('projectname'))?> · Basis: OpenWebSoccer-Sim</span>
</footer></main>
<script type="application/json" id="ac-context"><?=json_encode(array('csrf'=>$acCsrf,'modules'=>array_values($acVisible),'settings'=>$acSettings,'favorites'=>$adminFavorites,'preferences'=>$acPrefs,'current'=>$acPage['key']??'','areas'=>$acSearchAreas),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>

		<script src="https://code.jquery.com/jquery-latest.min.js"></script>
		<script src="bootstrap/js/bootstrap.bundle.min-new.js"></script>
		<script src="bootstrap-datepicker/js/bootstrap-datepicker.js"></script>
		<script src="bootstrap-datepicker/js/locales/bootstrap-datepicker.<?php echo $i18n->getCurrentLanguage(); ?>.js"></script>
		<script src="bootstrap-timepicker/js/bootstrap-timepicker.min.js"></script>
		<script src="select2/select2.min.js"></script>
		<?php if ($i18n->getCurrentLanguage() != "en"): ?>
		<?= '<script src="select2/select2_locale_'. $i18n->getCurrentLanguage() .'.js"></script>' ?>
		<?php endif; ?>
		<script src="markitup/jquery.markitup.js"></script>
		<?php if ($i18n->getCurrentLanguage() == "de"): ?>
			<script src="markitup/sets/ws/set_de.js"></script>
		<?php else: ?>
			<script src="markitup/sets/ws/set.js"></script>
		<?php endif; ?>
		<script src="js/admincenter.js?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/js/admincenter.js')); ?>"></script>
		<script src="js/admin-form-tabs.js?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/js/admin-form-tabs.js')); ?>"></script>
		<?php if ($site === 'ai-asset-generator'): ?>
			<script src="js/ai-asset-generator.js?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/js/ai-asset-generator.js')); ?>"></script>
		<?php endif; ?>
		<script src="js/bootbox.min.js"></script>
		<!--<script src="js/bootstrap-tag.js"></script>-->
		<script>
			$(function() {
				$(document).on("click", ".deleteBtn", function(e) {
					e.preventDefault();
					if (window.confirm("<?php echo getMessage("manage_delete_multiselect_confirm"); ?>")) {
						document.frmMain.submit();
					}
				});
				$(document).on("click", ".ac-delete-entity", function(e) {
                    if (!window.confirm(<?=json_encode(getMessage('manage_delete_link_confirm'),JSON_HEX_TAG)?>)) e.preventDefault();
                });
				$(document).on("click", ".deleteLink", function(e) {
					e.preventDefault();
					var link = $(this).attr("href");
					if (window.confirm("<?php echo getMessage("manage_delete_link_confirm"); ?>")) {
						window.location = link;
					}
				});
				$(".datepicker").datepicker({
					format: "<?php echo str_replace("Y", "yyyy",getConfig("date_format")); ?>",
					language: "<?php echo $i18n->getCurrentLanguage(); ?>",
					autoclose: true
				});
				// Bootstrap/backbox: stray .modal-backdrop can block all clicks (looks like "nothing works").
				function wsAdminRemoveOrphanBackdrops() {
					try {
						var open = document.querySelector('.modal.show');
						if (open) return;
						var backs = document.querySelectorAll('.modal-backdrop');
						if (!backs.length) return;
						for (var i = 0; i < backs.length; i++) backs[i].remove();
						document.body.classList.remove('modal-open');
						document.body.style.removeProperty('overflow');
						document.body.style.removeProperty('padding-right');
					} catch (e) {}
				}
				wsAdminRemoveOrphanBackdrops();
				setTimeout(wsAdminRemoveOrphanBackdrops, 50);
			});
		</script>
<script src="js/admincenter-2.js?v=<?= (int)filemtime(__DIR__ . '/js/admincenter-2.js') ?>"></script>
	</body>
</html>

