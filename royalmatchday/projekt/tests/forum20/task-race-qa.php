<?php
if (PHP_SAPI!=='cli' || getenv('RMD_FORUM_QA_DISPOSABLE')!=='1' || !ctype_digit((string)getenv('RMD_INSTALL_QA_PORT'))) throw new RuntimeException('Run on a disposable local MariaDB copy only.');
define('BASE_FOLDER',dirname(__DIR__,2));define('FOLDER_MODULES',BASE_FOLDER.'/modules');define('MODULE_CONFIG_FILENAME','module.xml');define('JOBS_CONFIG_FILE',BASE_FOLDER.'/admin/config/jobs.xml');define('TEMPLATES_FOLDER',BASE_FOLDER.'/templates');define('UPLOAD_FOLDER',BASE_FOLDER.'/uploads/');
spl_autoload_register(static function($class){foreach(['','constants/','domain/','converters/','skins/','models/','validators/','actions/','services/','jobs/','loginmethods/','events/','plugins/'] as $dir){$file=BASE_FOLDER.'/classes/'.$dir.$class.'.class.php';if(is_file($file)){require_once $file;return;}}});
require_once BASE_FOLDER.'/classes/WebSoccer.class.php';$conf=['projectname'=>'Royal Matchday','homepage'=>'http://localhost','context_root'=>'','date_format'=>'d.m.Y','time_offset'=>0,'timezone'=>'Europe/Berlin','skin'=>'default','messages_enabled'=>1,'playstyle_enabled'=>1];
$db=DbConnection::getInstance();$db->connect('127.0.0.1:'.getenv('RMD_INSTALL_QA_PORT'),'root','','rmd_install_http');
function check($value,$msg){if(!$value)throw new RuntimeException($msg);}
$q=static fn($sql,$p=[])=>RmdSpotlightService::query($db,$sql,$p);
$before=$q('SELECT COUNT(*) n FROM forum_thread')[0]['n'];$legacy=$q("SELECT id FROM forum_board WHERE slug='allgemeines'")[0]['id'];
$message=(int)getenv('RMD_FORUM_QA_MESSAGE');$uid=(int)getenv('RMD_FORUM_QA_USER');
if (!$message || !$uid) throw new RuntimeException('Fixture message and user are required.');
echo json_encode(RmdMatchdayTask::action(WebSoccer::getInstance(),$db,$message,$uid,'manual'),JSON_THROW_ON_ERROR)."\n";
