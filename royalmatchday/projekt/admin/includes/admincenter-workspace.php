<?php
/** Shared AdminCenter navigation. Native routes, entity registrations and rights remain authoritative. */
class AdminCenterWorkspace {
 public const VERSION='4.0.2';
 public const REQUIRED_MENU=array('frontend-navigation','admincenter-catalog','youthmatch');

 public static function categories(){
  $areas = array(
   'clubs'=>array('Vereine & Personal','shield','Vereine, Vereinsführung und Mitarbeiter'),
   'players'=>array('Spieler & Entwicklung','users','Spielerdaten, Training, Entwicklung und Nachwuchs'),
   'competitions'=>array('Wettbewerbe & Saisons','cup','Ligen, Turniere, Saisonplanung und Regelwerk'),
   'simulation'=>array('Spielbetrieb & Match-Engine','play','Spiele, Simulation, Schiedsrichter und Ticker'),
   'finance'=>array('Finanzen & Wirtschaft','server','Vereinsfinanzen, Transfers, Kredite und Erlöse'),
   'data'=>array('Importe & Datenqualität','server','Registrierte Importe und Datenprüfungen'),
   'media'=>array('Kommunikation','news','Spotlight, News, fmTV und Nachrichten'),
   'tests'=>array('Tests & Balancing','play','Vorhandene Simulations- und Aufstellungstests'),
   'system'=>array('System & Automatisierung','gear','Migrationen, Systembetrieb, Protokolle und Diagnose'),
   'help'=>array('Hilfe & Dokumentation','info','Spielanleitung und Modulregister'),
   'users'=>array('Manager & Benutzer','users','Manager, Bewerbungen, Zugriffsrechte und Sanktionen'),
   'infrastructure'=>array('Stadion & Infrastruktur','list','Stadien, Ausbau, Vereinsgelände und Fanshop'),
   'fans'=>array('Fans & Vereinsleben','shield','Fan-Angebote, Auszeichnungen und Vereinsgeschichte'),
   'community'=>array('Community','chat','Forum, Chat, Moderation und Umfragen'),
   'website'=>array('Website & Design','puzzle','Projektwebsite, Navigation, Medien und Gestaltung'),
  );
  foreach (self::navigationOverrides()['areas'] ?? array() as $key=>$name) {
   if (isset($areas[$key])) $areas[$key][0]=$name;
  }
  return $areas;
 }

 public static function navigationOverrides(){
  static $data;
  if ($data===null) {
   $file=__DIR__.'/../config/admincenter-navigation.inc.php';
   $data=is_file($file)?include $file:array();
   if (!is_array($data)) $data=array();
  }
  return $data;
 }

 public static function configuredModules(){
  return json_decode((string)file_get_contents(__DIR__.'/../config/admincenter-modules.json'),true)?:array();
 }

 public static function navigationDefinition(){
  static $definition;
  if ($definition===null) {
   $definition=json_decode((string)file_get_contents(__DIR__.'/../config/admincenter-navigation.json'),true,512,JSON_THROW_ON_ERROR);
  }
  return $definition;
 }

 public static function membership(){
  static $membership;
  if ($membership!==null) return $membership;
  $membership=array();
  foreach (self::navigationDefinition()['sections'] as $area=>$sections) {
   foreach ($sections as $section=>$group) {
    foreach ($group['modules'] as $position=>$id) {
     $membership[$id]=array('category'=>$area,'sectionId'=>$section,'position'=>$position);
    }
   }
  }
  foreach (self::navigationDefinition()['hubs'] as $id=>$hub) {
   foreach ($hub['tabs'] as $module=>$label) {
    if (isset($membership[$module])) {
     $membership[$module]+=['hub'=>$id,'hubTitle'=>$hub['title'],'tabTitle'=>$label];
    }
   }
  }
  return $membership;
 }

 public static function areas(array $modules){
  $areas=array();
  $definition=self::navigationDefinition()['sections'];
  foreach (self::categories() as $area=>$meta) {
   foreach ($definition[$area]??array() as $id=>$section) {
    $pages=array_filter($modules,static function($page)use($area,$id){
     return $page['category']===$area && ($page['sectionId']??null)===$id;
    });
    if (!$pages) continue;
    uasort($pages,static function($a,$b){
     return (($a['order']??0)<=>($b['order']??0)) ?: (($a['position']??0)<=>($b['position']??0)) ?: strnatcasecmp($a['title'],$b['title']);
    });
    $areas[$area][$id]=array('title'=>$section['title'],'icon'=>$section['icon'],'pages'=>$pages);
   }
  }
  return $areas;
 }

 public static function hubs(array $modules){
  $hubs=array();
  $byId=array_column($modules,null,'id');
  foreach (self::navigationDefinition()['hubs'] as $id=>$definition) {
   $tabs=array();
   foreach ($definition['tabs'] as $moduleId=>$label) {
    if (!isset($byId[$moduleId])) continue;
    $tabs[$moduleId]=$byId[$moduleId];
    $tabs[$moduleId]['tabDescription']=$definition['summaries'][$moduleId]??($byId[$moduleId]['description']??'');
   }
   if (!$tabs) continue;
   $first=reset($tabs);
   $hubs[$id]=array(
    'key'=>'hub:'.$id,'title'=>$definition['title'],'description'=>$definition['description'],
    'icon'=>$definition['icon'],'category'=>$first['category'],'sectionId'=>$first['sectionId'],
    'areaTitle'=>$first['areaTitle'],'section'=>$first['section'],'tabs'=>$tabs,
    'url'=>'index.php?site=admin-area&area='.rawurlencode($first['category']).'&hub='.rawurlencode($id),
   );
  }
  return $hubs;
 }

 public static function sectionEntries(array $pages,array $hubs){
  $entries=array();
  foreach ($pages as $page) {
   $hub=$page['hub']??null;
   if ($hub!==null) {
    if (isset($hubs[$hub]) && !isset($entries[$hubs[$hub]['key']])) {
     $entries[$hubs[$hub]['key']]=$hubs[$hub];
    }
   } else {
    $entries[$page['key']]=$page;
   }
  }
  return $entries;
 }

 public static function diagnostics(array $registered,array $catalog,array $entities){
  $issues=$ids=$routes=array();
  $areas=self::categories();
  $rows=self::configuredModules();
  $definition=self::navigationDefinition();
  $membership=self::membership();
  $seen=array();
  foreach ($definition['sections'] as $area=>$sections) {
   if (!isset($areas[$area])) $issues[]=array($area,'Unbekannte Hauptkategorie');
   foreach ($sections as $section=>$group) {
    foreach ($group['modules'] as $id) {
     if (isset($seen[$id])) $issues[]=array($id,'Doppelte Zuordnung zu einem Fachbereich');
     $seen[$id]=true;
    }
   }
  }
  foreach ($rows as $row) {
   $id=$row['id'];
   $entity=$row['entity']??'';
   $route=$entity?'manage|'.$entity:($row['filename']??$id).'|';
   if (isset($ids[$id])) $issues[]=array($id,'Doppelte Modul-ID');
   if (isset($routes[$route])) $issues[]=array($id,'Doppelte Route');
   $ids[$id]=true;$routes[$route]=true;
  }
  foreach (array_diff_key($seen,$ids) as $id=>$unused) $issues[]=array($id,'Fachbereich verweist auf eine unbekannte Modul-ID');
  $seenTabs=array();
  foreach ($definition['hubs'] as $hub=>$definitionItem) {
   $paths=array();
   foreach ($definitionItem['tabs'] as $id=>$title) {
    if (isset($seenTabs[$id])) $issues[]=array($id,'Modul ist mehreren Verwaltungszentralen zugeordnet');
    $seenTabs[$id]=true;
    if (!isset($membership[$id])) {
     $issues[]=array($id,'Tab ohne Modulzuordnung');
     continue;
    }
    $paths[$membership[$id]['category'].'/'.$membership[$id]['sectionId']]=true;
   }
   if (count($paths)!==1) $issues[]=array($hub,'Verwaltungszentrale ohne eindeutigen Fachbereich');
  }
  foreach ($catalog as $key=>$module) {
   $id=$module['id'];
   if (empty($module['permissionrole'])) $issues[]=array($id,'Berechtigungsrolle fehlt');
   if (!empty($module['visible']) && $module['category']!=='dashboard') {
    if (!isset($areas[$module['category']])) $issues[]=array($id,'Fachliche Kategorie fehlt');
    if (!isset($membership[$id])) $issues[]=array($id,'Fachbereich fehlt');
    if (empty($module['url']) || empty($module['title'])) $issues[]=array($id,'Suche und Favoriten benötigen Titel und Route');
   }
   if (!is_file(__DIR__.'/../pages/'.$module['filename'].'.php') || ($module['entity']!=='' && !isset($entities[$id]))) {
    $issues[]=array($id,'Route oder Entity fehlt');
   }
   foreach ($module['dependencies']??array() as $dependency) {
    if (!isset($registered[$dependency]) && !isset($ids[$dependency])) $issues[]=array($id,'Abhängigkeit fehlt: '.$dependency);
   }
  }
  $internal=array('ai-asset-generator-ajax','club-ground-world-panel','manage',
   'manage-match-complete','manage-match-playerstatistics','manage-match-reportitems',
   'managecuprounds','managecuprounds-generate','managecuprounds-groups');
  $files=array_column($catalog,'filename');
  foreach (glob(__DIR__.'/../pages/*.php') as $file) {
   $name=basename($file,'.php');
   if (substr($name,-4)==='.inc' || in_array($name,$internal,true) || in_array($name,$files,true)) continue;
   $issues[]=array($name,'Datei hat keine registrierte Verwaltungsroute');
  }
  $moduleRoot=__DIR__.'/../../modules';
  $checked=array();
  foreach ($registered as $id=>$entry) {
   $native=json_decode($entry,true);
   $owner=$native['module']??'';
   if ($owner==='' || isset($checked[$owner])) continue;
   $checked[$owner]=true;
   $xml=@simplexml_load_file($moduleRoot.'/'.$owner.'/module.xml');
   if (!$xml) {
    $issues[]=array($owner,'Moduldefinition nicht lesbar');
    continue;
   }
   foreach ($xml->xpath('/module/dependencies/dependency') as $dependency) {
    $required=(string)$dependency['module'];
    if (!is_file($moduleRoot.'/'.$required.'/module.xml')) $issues[]=array($owner,'Modulabhängigkeit fehlt: '.$required);
   }
  }
  return $issues;
 }

 public static function allowed(array $admin,array $p){return !empty($admin['r_admin'])||!empty($admin['r_demo'])||($p['permissionrole']??'')==='authenticated'||!empty($admin[$p['permissionrole']??'r_admin']);}
 public static function catalog(array $registered){
  $rows=self::configuredModules();$out=array();
  foreach($rows as $p){
   $native=isset($registered[$p['id']])?json_decode($registered[$p['id']],true):array();
   if(is_array($native)){
    if(array_key_exists('visible',$p)) unset($native['visible']);
    $p=array_replace($p,$native);
   }
   $p['entity']=$p['entity']??'';
   $p['filename']=$p['entity']?'manage':($p['filename']??$p['id']);
   $p['key']=$p['filename'].'|'.$p['entity'];
   $p['url']='index.php?site='.rawurlencode($p['filename']).($p['entity']?'&entity='.rawurlencode($p['entity']):'');
   $out[$p['key']]=$p;
  }
  // Native registrations stay searchable and retain their permissions pending explicit placement.
  foreach($registered as $id=>$raw){$p=json_decode($raw,true);if(!is_array($p))continue;$entity=$p['entity']??'';$file=$entity?'manage':($p['filename']??$id);$key=$file.'|'.$entity;if(isset($out[$key]))continue;$label=$entity?getMessage('entity_'.$entity):getMessage($id.'_navlabel');$out[$key]=array_merge($p,array('id'=>$id,'key'=>$key,'entity'=>$entity,'filename'=>$file,'url'=>'index.php?site='.rawurlencode($file).($entity?'&entity='.rawurlencode($entity):''),'title'=>strpos($label,'???')!==false?$id:$label,'description'=>'Fachliche Zuordnung im Modulregister erforderlich.','category'=>'','section'=>'','icon'=>'puzzle','visible'=>true));}
  $areas=self::categories();
  $membership=self::membership();
  $sections=self::navigationDefinition()['sections'];
  $overrides=self::navigationOverrides()['modules']??array();
  foreach ($out as $key=>&$page) {
   if (isset($membership[$page['id']])) $page=array_replace($page,$membership[$page['id']]);
   $override=$overrides[$key]??array();
   if (!empty($page['visible'])) {
    foreach (array('description','icon','order','menu') as $field) {
     if (array_key_exists($field,$override)) $page[$field]=$override[$field];
    }
    if (empty($page['hub']) && !in_array($page['id'],self::REQUIRED_MENU,true)
        && isset($sections[$override['category']??''][$override['sectionId']??''])) {
     $page['category']=$override['category'];
     $page['sectionId']=$override['sectionId'];
    }
    $page['section']=$sections[$page['category']][$page['sectionId']??'']['title']??'';
    if (in_array($page['id'],self::REQUIRED_MENU,true)) $page['menu']=true;
   }
   if ($page['id']==='frontend-navigation') $page['keywords']=array_merge($page['keywords']??array(),array('Frontend Navigation','Webseiten Navigation','Menü'));
   $page['areaTitle']=$areas[$page['category']][0]??'AdminCenter';
  }
  unset($page);
  uasort($out,function($a,$b){
   return (($a['order']??0)<=>($b['order']??0))?:strnatcasecmp($a['title'],$b['title']);
  });
  return $out;
 }
 public static function find(array $catalog,$site,$entity=''){$key=$site.'|'.$entity;return $catalog[$key]??null;}
 public static function canRoute(array $catalog,array $admin,$site,$entity=''){
  if(in_array($site,array('ai-asset-generator-ajax','club-ground-world-panel'),true))return false;
  if($site==='manage'&&$entity==='manager-stock-listing')$entity='manager-stock-listings';
  $p=self::find($catalog,$site,$entity);if($p)return self::allowed($admin,$p);
  // Native subordinate match/cup views use the same game administration right.
  if(in_array($site,array('manage-match-complete','manage-match-playerstatistics','manage-match-reportitems','managecuprounds','managecuprounds-generate','managecuprounds-groups'),true))return !empty($admin['r_admin'])||!empty($admin['r_demo'])||!empty($admin['r_spiele']);
  return !empty($admin['r_admin'])||!empty($admin['r_demo']);
 }
 public static function visible(array $catalog,array $admin){return array_filter($catalog,function($p)use($admin){return !empty($p['visible'])&&self::allowed($admin,$p);});}
 public static function preferences($id){$file=__DIR__.'/../config/admin-workspace-'.(int)$id.'.inc.php';$data=is_file($file)?include $file:array();return is_array($data)?$data:array();}
 public static function savePreferences($id,array $data){$dir=__DIR__.'/../config';$file=$dir.'/admin-workspace-'.(int)$id.'.inc.php';$tmp=tempnam($dir,'workspace-');if(!$tmp)throw new RuntimeException('Persönliche Einstellungen konnten nicht gespeichert werden.');$text='<?php /* Persönliches AdminCenter-Layout; keine Zugangsdaten. */ return '.var_export($data,true).';';if(file_put_contents($tmp,$text,LOCK_EX)===false){@unlink($tmp);throw new RuntimeException('Layoutdatei nicht beschreibbar.');}@chmod($tmp,0600);if(!@rename($tmp,$file)){@unlink($tmp);throw new RuntimeException('Layoutdatei konnte nicht ersetzt werden.');}}
 public static function settingIndex($settings,$messages){$out=array();foreach($settings as $id=>$raw){$p=is_array($raw)?$raw:json_decode($raw,true);$key='settings_label_'.$id;$label=$messages[$key]??'';if(is_array($label))$label='';$out[]=array('id'=>$id,'title'=>strip_tags($label?:str_replace('_',' ',$id)),'description'=>strip_tags((string)($messages[$key.'_help']??'')),'category'=>$p['category']??'general','type'=>$p['type']??'text');}return $out;}
 public static function query($db,$sql){try{$r=$db->connection->query($sql);if(!$r)return array();$rows=$r->fetch_all(MYSQLI_ASSOC);$r->free();return $rows;}catch(Throwable $e){return array();}}
 public static function count($db,$table,$where='1=1'){if(!preg_match('/^[a-z_]+$/',$table))return null;$r=self::query($db,'SELECT COUNT(*) n FROM `'.$table.'` WHERE '.$where);return isset($r[0]['n'])?(int)$r[0]['n']:null;}
 public static function actionConfirmed(string $csrf){
  return ($_SERVER['REQUEST_METHOD']??'')==='POST'
   && is_string($_POST['admincenter_csrf']??null)
   && hash_equals($csrf,$_POST['admincenter_csrf']);
 }
 public static function recordMedia(string $entity){
  $images=array(
   'club'=>array('bild','entity_club_name','shield',array('club')),
   'player'=>array('picture','entity_player_nachname','users',array('player')),
   'league'=>array('logo','entity_league_name','cup',array('league')),
   'trainer'=>array('picture','entity_trainer_name','users',array('staff','staffs','personnel')),
  );
  return $images[$entity]??null;
 }

 public static function recordMediaUrl(array $media,$value){
  $file=basename((string)$value);
  if ($file==='') return '';
  foreach ($media[3] as $folder) {
   if (is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$file)) return '../uploads/'.$folder.'/'.rawurlencode($file);
  }
  return '';
 }
 public static function recordSearch($db,array $catalog,array $admin,string $term){
  $sources=array(
   'club'=>array('verein','name'),
   'player'=>array('spieler','nachname'),
   'league'=>array('liga','name'),
   'users'=>array('user','nick'),
  );
  $found=array();
  $pattern=strtr($term,array('!'=>'!!','%'=>'!%','_'=>'!_')).'%';
  foreach ($sources as $entity=>[$table,$label]) {
   $page=self::find($catalog,'manage',$entity);
   if (!$page || !self::allowed($admin,$page)) continue;
   try {
    $stmt=$db->connection->prepare("SELECT id, `$label` AS title FROM `$table` WHERE `$label` LIKE ? ESCAPE '!' ORDER BY `$label`,id LIMIT 5");
    $stmt->bind_param('s',$pattern);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
     $found[]=array('title'=>$row['title'],'area'=>$page['areaTitle'],'type'=>$page['title'],'url'=>$page['url'].'&show=edit&id='.(int)$row['id']);
    }
    $stmt->close();
   } catch (Throwable $error) { continue; }
  }
  return $found;
 }
 public static function controlStatus($db, array $catalog, array $admin, bool $includeDetails = true): array {
  $now = new DateTimeImmutable();
  $start = $now->setTime(0, 0)->getTimestamp();
  $end = $now->setTime(0, 0)->modify('+1 day')->getTimestamp();
  $counts = [];
  $agenda = [];
  foreach ([
   ['match', 'spiel', 'datum', 'Spiele'],
   ['youthmatch', 'youthmatch', 'matchdate', 'Jugendspiele'],
  ] as [$entity, $table, $dateField, $label]) {
   if (!self::canRoute($catalog, $admin, 'manage', $entity)) continue;
   $range = "$dateField >= $start AND $dateField < $end";
   $counts[] = self::count($db, $table, $range);
   if (!$includeDetails) continue;
   $rows = self::query($db, "SELECT $dateField AS event_at, COUNT(*) AS total FROM $table WHERE $range GROUP BY $dateField ORDER BY $dateField LIMIT 12");
   foreach ($rows as $row) {
    $agenda[] = [
     'at' => (int)$row['event_at'],
     'label' => $row['total'].' '.$label,
     'url' => 'index.php?site=manage&entity='.$entity,
    ];
   }
  }
  $jobsVisible = self::canRoute($catalog, $admin, 'job-scheduler');
  $active = $jobsVisible ? self::count($db, 'core_job_state', "status='running' AND locked_until > ".$now->getTimestamp()) : null;
  $jobs = $jobsVisible && $includeDetails
   ? self::query($db, "SELECT job_id, job_name, status, last_finished_at, next_run_at, locked_until
      FROM core_job_state WHERE enabled=1 OR status IN ('failed', 'running')
      ORDER BY FIELD(status, 'failed', 'running') DESC, last_finished_at DESC, job_id LIMIT 8")
   : [];
  $tickets = self::canRoute($catalog, $admin, 'support-tickets-admin')
   ? self::count($db, 'support_ticket', "user_id>0 AND status IN ('offen','in_bearbeitung','rueckfrage','beantwortet')")
   : null;
  usort($agenda, static function ($a, $b) { return $a['at'] <=> $b['at']; });
  $clock = $now->format('d.m.Y, H:i');
  return [
   'games' => $counts && !in_array(null, $counts, true) ? array_sum($counts) : null,
   'active' => $active,
   'tickets' => $tickets,
   'agenda' => array_slice($agenda, 0, 12),
   'jobs' => $jobs,
   'clock' => $clock,
  ];
 }

 public static function snapshot($db,array $catalog,array $admin){
  $can=function($route,$entity='')use($catalog,$admin){return self::canRoute($catalog,$admin,$route,$entity);};$metrics=array();
  foreach(array(array('Manager','manage','users','user'),array('Vereine','manage','club','verein'),array('Wettbewerbe','competition-management','','liga'),array('Berechnete Spiele','manage','match','spiel'),array('Forenbeiträge','community-forum-admin','','forum_post')) as $m){if($can($m[1],$m[2]))$metrics[]=array('label'=>$m[0],'value'=>self::count($db,$m[3],$m[3]==='spiel'?"berechnet='1'":($m[3]==='forum_post'?'deleted_at=0':'1=1')),'url'=>'index.php?site='.$m[1].($m[2]?'&entity='.$m[2]:''),'icon'=>array('users','shield','ball','play','chat')[count($metrics)]??'ball');}
  $tasks=array();foreach(array(array('Support-Tickets','support-tickets-admin','support_ticket',"user_id>0 AND status IN ('offen','in_bearbeitung','rueckfrage','beantwortet')"),array('Gemeldete Forenbeiträge','community-forum-admin','forum_report',"status='open'"),array('Gemeldete Chatnachrichten','community-chat-admin','home_shoutbox_report','1=1'),array('Gemeldete Social-Kommentare','social-feed-reports','social_feed_comment_report','status=0'),array('Vereinsbewerbungen','club-takeover-applications','club_takeover_application',"status='pending'"),array('Reservekader-Anmeldungen','reserve-squad-applications','reserve_squad_application',"status='pending'")) as $t){if($can($t[1]))$tasks[]=array('title'=>$t[0],'url'=>'index.php?site='.$t[1],'count'=>self::count($db,$t[2],$t[3]));}
  $cx=self::query($db,'SELECT VERSION() version');$database=$cx[0]['version']??'Nicht verfügbar';$jobs=$can('job-scheduler')?self::count($db,'core_job_run',"status='failed'"):null;
  $activities=$can('admin-audit-log')?self::query($db,'SELECT admin_name,summary,created_at,severity FROM admin_action_audit ORDER BY created_at DESC,id DESC LIMIT 12'):array();
  $maintenance=false;if(function_exists('getConfig'))$maintenance=(string)getConfig('offline','online')==='offline' || (bool)SeasonMaintenanceService::active($db);
  return array('metrics'=>$metrics,'tasks'=>$tasks,'database'=>$database,'php'=>PHP_VERSION,'memory'=>memory_get_usage(true),'memory_limit'=>ini_get('memory_limit'),'activities'=>$activities,'job_errors'=>$jobs,'maintenance'=>$maintenance,'connected'=>count($cx)>0);
 }
}
function acActionField(string $csrf){
 return '<input type="hidden" name="admincenter_csrf" value="'.acEsc($csrf).'">';
}
function acEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function acIcon($key){$paths=array('gear'=>'M10 3h4l1 3 3 1 3-1 2 4-2 2v3l2 2-2 4-3-1-3 1-1 3h-4l-1-3-3-1-3 1-2-4 2-2v-3L1 10l2-4 3 1 3-1z M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0','users'=>'M9 13a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M2 21v-2a7 7 0 0 1 14 0v2 M18 5a4 4 0 0 1 0 8 M20 16l2 5','ball'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M12 7l5 4-2 6H9l-2-6z M12 2v5 M22 10l-5 1 M18 20l-3-3 M6 20l3-3 M2 10l5 1','play'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M10 8l7 4-7 4z','chat'=>'M21 11a9 8 0 0 1-9 8H6l-4 3 1-7a9 8 0 1 1 18-4 M7 11h.1 M12 11h.1 M17 11h.1','puzzle'=>'M3 3h6a3 3 0 1 0 6 0h6v6a3 3 0 1 0 0 6v6h-6a3 3 0 1 0-6 0H3v-6a3 3 0 1 0 0-6z','home'=>'M2 11L12 2l10 9 M5 9v13h5v-7h4v7h5V9','shield'=>'M12 2l9 4v7c0 5-5 8-9 10-4-2-9-5-9-10V6z','cup'=>'M6 3h12v6c0 8-12 8-12 0z M6 5H2v3c0 3 2 4 5 4 M18 5h4v3c0 3-2 4-5 4 M12 15v6 M7 22h10','search'=>'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0 M15 15l7 7','bell'=>'M4 17h16l-2-4V9a6 6 0 0 0-12 0v4z M10 21h4','menu'=>'M3 6h18 M3 12h18 M3 18h18','arrow'=>'M14 7l-5 5 5 5','bolt'=>'M13 2L4 14h7l-1 8 10-13h-8z','info'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M12 10v7 M12 6h.1','list'=>'M8 5h14 M8 12h14 M8 19h14 M2 5h.1 M2 12h.1 M2 19h.1','server'=>'M3 3h18v7H3z M3 14h18v7H3z M7 6h.1 M7 17h.1','check'=>'M4 12l5 5L20 6','calendar'=>'M3 5h18v17H3z M7 2v6 M17 2v6 M3 11h18','news'=>'M3 3h18v19H3z M7 7h10 M7 11h10 M7 15h10 M7 19h5','close'=>'M5 5l14 14 M19 5L5 19');$d=$paths[$key]??$paths['gear'];return '<svg class="ac-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';}
