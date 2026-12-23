<?php
// Read published local integration fixtures and render the actual manager Twig view.
// Requires an existing isolated schema created by tests/club-ground-regional.php.
if(PHP_SAPI!=='cli'||!getenv('GROUND30_TEST_DB')||empty($argv[1]))exit(2);
require __DIR__.'/club-ground30/bootstrap.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
interface IModel {}
require dirname(__DIR__).'/classes/models/StadiumEnvironmentModel.class.php';
function hasMessage($key){return false;}
function getMessage($key,...$args){return $key;}
class TeamsDataService {
 public static function getTeamById($web,$db,$id){return $db->querySelect('id AS team_id,name AS team_name','verein','id=%d',$id)->fetch_assoc();}
}
class StadiumsDataService {
 public static function getStadiumByTeamId($web,$db,$id){return $db->querySelect('*','stadion','team_id=%d',$id)->fetch_assoc();}
}
class MatchesDataService {
 public static function getNextMatches(...$args){return [];}
}
class GroundManagerWeb extends WebSoccer {
 public $user;
 public string $site='';
 public string $tab='';
 public string $focus='all';
 public function __construct(){
  $this->user=new class {
   public int $id=7;
   public string $username='Manager';
   public string $profilepicture='';
   public function getClubId($web,$db){return 1;}
  };
 }
 public function getUser(){return $this->user;}
 public function getRequestParameter($key){return match($key){'site'=>$this->site,'ground_tab'=>$this->tab,'focus'=>$this->focus,'page'=>'stadiumenvironment',default=>''};}
 public function getPageId(){return 'stadiumenvironment';}
 public function getConfig($key,$default=''){return $default;}
 public function getInternalUrl($page,$query=''){return '?page='.$page.($query?'&'.$query:'');}
 public function getInternalActionUrl($action,$query=''){return '?action='.$action.($query?'&'.$query:'');}
 public function getFormattedDatetime($stamp,$i18n=null){return date('d.m.Y H:i',$stamp);}
}
$root=dirname(__DIR__);
spl_autoload_register(static function($class)use($root){
 if(!str_starts_with($class,'Twig\\'))return;
 $file=$root.'/lib/Twig/'.str_replace('\\','/',substr($class,5)).'.php';
 if(is_file($file))require $file;
});
$twig=new Twig\Environment(new Twig\Loader\ChainLoader([
 new Twig\Loader\ArrayLoader(['layoutwithoutsidebar.twig'=>'<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/css/blueprint-global-header.css"><link rel="stylesheet" href="/css/konzept-stadium.css"><link rel="stylesheet" href="/css/font-awesome.min.css"><style>html,body{margin:0}body{background:#f3f7fc}</style>{% block page_head_assets %}{% endblock %}</head><body>{% include "navigationbar.twig" %}<main id="contentArea">{% block page_content %}{% endblock %}</main></body></html>']),
 new Twig\Loader\FilesystemLoader($root.'/templates/default')
]));
$web=new GroundManagerWeb;
$twig->addGlobal('env',$web);
$twig->addGlobal('viewHandler',new class {public function renderOptionalBlock(...$args){return '';}});
$twig->addGlobal('i18n',new class {public function getMessage($key,...$args){return $key;}});
$twig->compileSource($twig->getLoader()->getSourceContext('navigationbar.twig'));
$published=(new ClubGroundEditorService($db))->published(1);
foreach($published as $row){
 $role=$row['scene']['generator']['target']??null;
 if(!in_array($role,['stadium','club'],true))continue;
 $web->site='site_'.$row['id'];
 $page=(new StadiumEnvironmentModel($db,new I18n,$web))->getTemplateParameters();
 if($page['ground']['published_revision_id']!==(int)$row['published_revision_id'])throw new RuntimeException('Falsche veröffentlichte Revision');
 if($role==='club'){
  $damaged=$row['scene'];
  $damaged['objects'][]=['id'=>'photo_site_background','kind'=>'image','layer'=>'background','asset_id'=>9999];
  foreach($damaged['layers'] as &$layer)if(in_array($layer['id'],['terrain','buildings','environment'],true))$layer['visible']=false;
  unset($layer);
  $projection=new ReflectionMethod(ClubGroundPublishedViewService::class,'geographicScene');
  $clean=$projection->invoke(null,$damaged);
  if(in_array('photo_site_background',array_column($clean['objects'],'id'),true)||
     !array_column($clean['layers'],'visible','id')['buildings']||
     !in_array('photo_site_background',array_column($damaged['objects'],'id'),true)){
   throw new RuntimeException('Foto-Unterdrückung hat den Standort oder die Ausgangsdaten verändert.');
  }
  echo "PASS Alt-Fotohintergrund wird nur in der Anzeige unterdrückt\n";
 }
 $file=$argv[1].'/'.$role.'.html';
 file_put_contents($file,$twig->render('views/stadiumenvironment.twig',$page));
 $web->tab='sites';
 $geographic=(new StadiumEnvironmentModel($db,new I18n,$web))->getTemplateParameters();
 file_put_contents($argv[1].'/'.$role.'-geo.html',$twig->render('views/stadiumenvironment.twig',$geographic));
 $web->tab='';
 echo $role.' Revision #'.$row['published_revision_id'].' · '.$file.PHP_EOL;
}
