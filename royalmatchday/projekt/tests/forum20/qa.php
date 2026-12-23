<?php
if (PHP_SAPI!=='cli' || getenv('RMD_FORUM_QA_DISPOSABLE')!=='1' || !ctype_digit((string)getenv('RMD_INSTALL_QA_PORT'))) throw new RuntimeException('Run on a disposable local MariaDB copy only.');
define('BASE_FOLDER',dirname(__DIR__,2));define('FOLDER_MODULES',BASE_FOLDER.'/modules');define('MODULE_CONFIG_FILENAME','module.xml');define('JOBS_CONFIG_FILE',BASE_FOLDER.'/admin/config/jobs.xml');define('TEMPLATES_FOLDER',BASE_FOLDER.'/templates');define('UPLOAD_FOLDER',BASE_FOLDER.'/uploads/');
spl_autoload_register(static function($class){foreach(['','constants/','domain/','converters/','skins/','models/','validators/','actions/','services/','jobs/','loginmethods/','events/','plugins/'] as $dir){$file=BASE_FOLDER.'/classes/'.$dir.$class.'.class.php';if(is_file($file)){require_once $file;return;}}});
require_once BASE_FOLDER.'/classes/WebSoccer.class.php';$conf=['projectname'=>'Royal Matchday','homepage'=>'http://localhost','context_root'=>'','date_format'=>'d.m.Y','time_offset'=>0,'timezone'=>'Europe/Berlin','skin'=>'default','messages_enabled'=>1,'playstyle_enabled'=>1];
$db=DbConnection::getInstance();$db->connect('127.0.0.1:'.getenv('RMD_INSTALL_QA_PORT'),'root','','rmd_install_http');
function check($value,$msg){if(!$value)throw new RuntimeException($msg);}
$q=static fn($sql,$p=[])=>RmdSpotlightService::query($db,$sql,$p);
$before=$q('SELECT COUNT(*) n FROM forum_thread')[0]['n'];$legacy=$q("SELECT id FROM forum_board WHERE slug='allgemeines'")[0]['id'];
$result=DatabaseMigrationService::executeMigration($db,'202612200001',1);echo json_encode(array_intersect_key($result,array_flip(["status","error","success","message"])),JSON_UNESCAPED_UNICODE)."\n";check(RmdForumStructure::ready($db),'migration ready');
$counts=static fn()=>[$q('SELECT COUNT(*) n FROM forum_category')[0]['n'],$q('SELECT COUNT(*) n FROM forum_board')[0]['n'],$q('SELECT COUNT(*) n FROM community_chat_channel')[0]['n']];$n=$counts();RmdForumStructure::synchronize($db);check($n===$counts(),'idempotent sync');check($before===$q('SELECT COUNT(*) n FROM forum_thread')[0]['n'],'existing topics preserved');check($legacy===$q("SELECT id FROM forum_board WHERE rmd_key='community:0'")[0]['id'],'old Allgemeines reused');
$uid=(int)$q("SELECT id FROM user WHERE status='1' ORDER BY id LIMIT 1")[0]['id'];$public=RmdForumStructure::allowedBoards($db,$uid,false,'read');$admin=RmdForumStructure::allowedBoards($db,$uid,true,'read');$test=(int)$q("SELECT id FROM forum_board WHERE rmd_key='internal:admin:11'")[0]['id'];check(!in_array($test,$public,true)&&in_array($test,$admin,true),'admin board isolation');
$league=(int)$q('SELECT id FROM liga WHERE is_reserve=0 LIMIT 1')[0]['id'];check(RmdForumStructure::reportBoard($db,$league,'',false)>0 && RmdForumStructure::reportBoard($db,$league,'',false)!==RmdForumStructure::reportBoard($db,$league,'',true),'separate report boards');
check(!RmdForumStructure::roleAllowed('sport_court',0,'',[['team_role'=>'transfer_committee','league_id'=>0,'country'=>'']],false),'department separation');check(!RmdForumStructure::roleAllowed('league_editor',99,'Deutschland',[['team_role'=>'league_editor','league_id'=>1,'country'=>'Deutschland']],false),'league separation');
echo json_encode(['counts'=>$n,'manager_boards'=>count($public),'admin_boards'=>count($admin)],JSON_UNESCAPED_UNICODE)."\n";

$q('INSERT INTO rmd_ingame_admin(user_id,enabled) VALUES(?,1) ON DUPLICATE KEY UPDATE enabled=1,admin_id=NULL',[$uid]);
$pair=['preview_title'=>'QA Vorbericht','review_title'=>'QA Nachbericht','preview_html'=>'<article>Fiktiver Ausblick</article>','review_html'=>'<article>Fiktiver Rückblick</article>'];
$demo=RmdForumStructure::publishDemo($db,$uid,'qa',$pair);check($demo['preview']!==$demo['review'],'demo separate');check($demo===RmdForumStructure::publishDemo($db,$uid,'qa',$pair),'demo idempotence');
foreach($demo as $id){$row=$q('SELECT T.board_id,P.rmd_report_html FROM forum_thread T JOIN forum_post P ON P.thread_id=T.id WHERE T.id=?',[$id])[0];check(!in_array((int)$row['board_id'],$public,true),'demo privacy');check(str_contains($row['rmd_report_html'],'Fiktiver'),'full report HTML');}
try {RmdForumStructure::requireSafeMove($db,$test,$public[0]);throw new RuntimeException('private move allowed');}catch(DomainException $e){}
echo "Demo reports and private movement checks passed\n";

$q("INSERT INTO rmd_team_assignment(user_id,team_role,league_id,country,starts_at,created_by) VALUES(?,'league_editor',?,'',?,?)",[$uid,$league,time()-1,$uid]);
$assignment=(int)$db->getLastInsertedId();$granted=RmdForumStructure::allowedBoards($db,$uid,false,'read');$own=(int)$q('SELECT id FROM forum_board WHERE rmd_key=?',['internal:league:'.$league])[0]['id'];$other=(int)$q('SELECT id FROM forum_board WHERE rmd_key LIKE ? AND id<>? LIMIT 1',['internal:league:%',$own])[0]['id'];check(in_array($own,$granted,true)&&!in_array($other,$granted,true),'live league assignment and scope');
$q('UPDATE rmd_team_assignment SET revoked_at=? WHERE id=?',[time(),$assignment]);check(!in_array($own,RmdForumStructure::allowedBoards($db,$uid,false,'read'),true),'live revocation');
echo "Live assignment and revocation passed\n";
$q('UPDATE rmd_ingame_admin SET enabled=0 WHERE user_id=?',[$uid]);
$chatClass=new ReflectionClass(CommunityChatService::class);$chat=$chatClass->newInstanceWithoutConstructor();
foreach(['db'=>$db,'uid'=>$uid,'admin'=>false] as $property=>$value) $chatClass->getProperty($property)->setValue($chat,$value);
$channels=$chatClass->getMethod('channels')->invoke($chat);$permission=$chatClass->getMethod('permission');
$editorChannel=array_values(array_filter($channels,static fn($c)=>($c['rmd_role']??'')==='league_editor'))[0];
$adminChannel=array_values(array_filter($channels,static fn($c)=>($c['rmd_role']??'')==='admin'))[0];
check(!$permission->invoke($chat,$editorChannel,'read')&&!$permission->invoke($chat,$adminChannel,'read'),'chat manager denied');
$q('UPDATE rmd_team_assignment SET revoked_at=0 WHERE id=?',[$assignment]);
check($permission->invoke($chat,$editorChannel,'read')&&!$permission->invoke($chat,$adminChannel,'read'),'chat role separation');
$q('UPDATE rmd_team_assignment SET revoked_at=? WHERE id=?',[time(),$assignment]);
check(!$permission->invoke($chat,$editorChannel,'read'),'chat role revoked');
echo "Chat role separation and revocation passed\n";
$match=$q("SELECT M.id,M.liga_id FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein WHERE M.spieltyp='Ligaspiel' AND M.liga_id>0 AND M.saison_id>0 AND M.spieltag>0 LIMIT 1")[0]??null;
if (!$match) {
    $clubs=$q('SELECT id FROM verein ORDER BY id LIMIT 2');
    $season=$q('SELECT id FROM saison ORDER BY id LIMIT 1')[0]??null;
    if(count($clubs)===2 && $season) {
        $q("INSERT INTO spiel(spieltyp,liga_id,saison_id,spieltag,datum,home_verein,gast_verein,home_tore,gast_tore,berechnet) VALUES('Ligaspiel',?,?,1,?,?,?,2,1,'1')",[$league,(int)$season['id'],time()-3600,(int)$clubs[0]['id'],(int)$clubs[1]['id']]);
        $match=['id'=>(int)$db->getLastInsertedId(),'liga_id'=>$league];
    }
}
if ($match) {
    foreach(['spieltag_vorschau','spieltag_bericht'] as $category) {
        $q('INSERT INTO league_news(liga_id,title,author_user_id,category,created_at,published) VALUES(?,?,?,?,?,1)',[(int)$match['liga_id'],'QA Matchday',$uid,$category,time()]);
        $id=(int)$db->getLastInsertedId();
        $q('INSERT INTO league_news_block(news_id,sort_order,block_type,content_json) VALUES(?,1,?,?)',[$id,LeagueNewsDataService::BLK_MATCH,json_encode(['spiel_id'=>(int)$match['id']])]);
        $thread=RmdForumStructure::publishReport($db,WebSoccer::getInstance(),$id);
        check($thread>0,'actual report created');
        $article=$q('SELECT T.board_id,P.rmd_report_html FROM forum_thread T JOIN forum_post P ON P.thread_id=T.id WHERE T.id=?',[$thread])[0];
        check((int)$article['board_id']===RmdForumStructure::reportBoard($db,(int)$match['liga_id'],'',$category==='spieltag_bericht'),'report routed to correct board');
        check(str_contains($article['rmd_report_html'],'rmd-matchday-report'),'complete report markup');
        check($thread===RmdForumStructure::publishReport($db,WebSoccer::getInstance(),$id),'actual report idempotent');
    }
    echo "Real fixture reports created and retried\n";
} else echo "SKIP: No league match fixture available\n";

