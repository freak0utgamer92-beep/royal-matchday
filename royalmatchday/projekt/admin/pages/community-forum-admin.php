<?php
if (!isset($admin['r_admin']) || !$admin['r_admin']) { echo '<div class="alert alert-danger">Keine Berechtigung.</div>'; return; }
$cx = $db->connection;
require_once __DIR__.'/../../classes/services/CommunityForumViewConfig.class.php';
require_once __DIR__.'/../../classes/services/CommunityForumThreadConfig.class.php';
require_once __DIR__.'/../../classes/services/CommunityForumEditorConfig.class.php';
function cfae($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function cfaq($cx, $sql) { $r=$cx->query($sql); if (!$r) throw new RuntimeException($cx->error); return $r; }
function cfai($cx, $name) { return '`' . str_replace('`','',(string)$name) . '`'; }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['forum_admin_csrf'])) $_SESSION['forum_admin_csrf']=bin2hex(random_bytes(24));
$notice=''; $error='';
try {
  if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['forum_admin_csrf'],(string)($_POST['csrf']??''))) throw new RuntimeException('Formular abgelaufen.');
    $action=(string)($_POST['action']??''); $now=time();
    if ($action==='sync-rmd-forum') {
      if (!RmdForumStructure::ready($db)) throw new RuntimeException('Bitte Forum-2.0-Migration ausführen.');
      RmdForumStructure::synchronize($db);
      $notice='Forumstruktur synchronisiert.';
    } elseif ($action==='save-category') {
      $id=(int)($_POST['id']??0); $title=trim((string)($_POST['title']??'')); $desc=trim((string)($_POST['description']??'')); $vis=in_array($_POST['visibility']??'',array('public','private','hidden'),true)?$_POST['visibility']:'public';
      if ($title==='') throw new RuntimeException('Kategorie benötigt einen Namen.');
      if ($id) { $s=$cx->prepare('UPDATE forum_category SET title=?,description=?,visibility=?,active=?,sort_order=? WHERE id=?'); $active=!empty($_POST['active'])?1:0;$sort=(int)($_POST['sort_order']??0);$s->bind_param('sssiii',$title,$desc,$vis,$active,$sort,$id); }
      else { $s=$cx->prepare("INSERT INTO forum_category(title,description,visibility,active,sort_order,created_at) VALUES(?,?,?,?,?,?)");$active=1;$sort=(int)($_POST['sort_order']??0);$s->bind_param('sssiii',$title,$desc,$vis,$active,$sort,$now); }
      if(!$s->execute()) throw new RuntimeException($s->error); $s->close(); $notice='Kategorie gespeichert.';
    } elseif ($action==='save-board') {
      $id=(int)($_POST['id']??0);$cat=(int)$_POST['category_id'];$parent=(int)($_POST['parent_id']??0);$title=trim((string)$_POST['title']);$desc=trim((string)($_POST['description']??''));$vis=in_array($_POST['visibility']??'',array('public','private','hidden'),true)?$_POST['visibility']:'public';$read=!empty($_POST['read_only'])?1:0;$upload=!empty($_POST['upload_enabled'])?1:0;$sort=(int)($_POST['sort_order']??0);$slug=strtolower(trim(preg_replace('/[^a-z0-9]+/i','-',iconv('UTF-8','ASCII//TRANSLIT',$title)),'-'));
      if ($title===''||!$cat) throw new RuntimeException('Forum benötigt Kategorie und Namen.');
      if ($id) { $s=$cx->prepare('UPDATE forum_board SET category_id=?,parent_id=?,title=?,description=?,slug=?,sort_order=?,visibility=?,read_only=?,upload_enabled=? WHERE id=?');$s->bind_param('iisssisiii',$cat,$parent,$title,$desc,$slug,$sort,$vis,$read,$upload,$id); }
      else { $s=$cx->prepare('INSERT INTO forum_board(category_id,parent_id,title,description,slug,sort_order,visibility,read_only,upload_enabled,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)');$s->bind_param('iisssisiii',$cat,$parent,$title,$desc,$slug,$sort,$vis,$read,$upload,$now); }
      if(!$s->execute()) throw new RuntimeException($s->error);$s->close();$notice='Forum gespeichert.';
    } elseif ($action==='save-group') {
      $name=trim((string)($_POST['name']??''));$desc=trim((string)($_POST['description']??'')); if($name==='')throw new RuntimeException('Gruppenname fehlt.');
      $s=$cx->prepare('INSERT INTO forum_group(name,description,sort_order) VALUES(?,?,?) ON DUPLICATE KEY UPDATE description=VALUES(description),sort_order=VALUES(sort_order)');$sort=(int)($_POST['sort_order']??0);$s->bind_param('ssi',$name,$desc,$sort);$s->execute();$s->close();$notice='Gruppe gespeichert.';
    } elseif ($action==='save-permission') {
      $board=(int)$_POST['board_id'];$group=(int)$_POST['group_id'];$key=(string)$_POST['permission_key'];$decision=(string)$_POST['decision'];
      $allowed=array('view','read','create_thread','reply','upload','moderate');if(!in_array($key,$allowed,true)||!in_array($decision,array('inherit','allow','deny'),true))throw new RuntimeException('Ungültiges Recht.');
      $s=$cx->prepare('INSERT INTO forum_permission(board_id,group_id,permission_key,decision) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE decision=VALUES(decision)');$s->bind_param('iiss',$board,$group,$key,$decision);$s->execute();$s->close();$notice='Recht gespeichert.';
    } elseif ($action==='save-moderator') {
      $board=(int)$_POST['board_id'];$user=(int)$_POST['user_id'];$remove=!empty($_POST['remove']);
      $s=$cx->prepare($remove?'DELETE FROM forum_moderator WHERE board_id=? AND user_id=?':'INSERT IGNORE INTO forum_moderator(board_id,user_id,created_at) VALUES(?,?,?)');
      if($remove)$s->bind_param('ii',$board,$user);else$s->bind_param('iii',$board,$user,$now);$s->execute();$s->close();$notice=$remove?'Moderator entfernt.':'Moderator zugewiesen.';
    } elseif ($action==='assign-group') {
      $group=(int)$_POST['group_id'];$user=(int)$_POST['user_id'];$remove=!empty($_POST['remove']);
      $s=$cx->prepare($remove?'DELETE FROM forum_user_group WHERE group_id=? AND user_id=?':'INSERT IGNORE INTO forum_user_group(group_id,user_id) VALUES(?,?)');$s->bind_param('ii',$group,$user);$s->execute();$s->close();$notice=$remove?'Gruppenzuordnung entfernt.':'Benutzer der Gruppe zugewiesen.';
    } elseif ($action==='save-editor-content') {
      $scope=max(0,(int)($_POST['scope_board']??0));$key=$scope?'editor_content_'.$scope:'editor_content';
      if($scope){$s=$cx->prepare('SELECT id FROM forum_board WHERE id=?');$s->bind_param('i',$scope);$s->execute();if(!$s->get_result()->fetch_assoc())throw new RuntimeException('Forum nicht gefunden.');$s->close();}
      if($scope&&!empty($_POST['inherit'])){$s=$cx->prepare('DELETE FROM forum_setting WHERE setting_key=?');$s->bind_param('s',$key);}
      else{$input=(array)($_POST['editor']??array());foreach(CommunityForumEditorConfig::labels() as $flag=>$label)$input[$flag]=!empty($input[$flag]);$input['allowed_tags']=array_keys((array)($_POST['allowed_tags']??array()));$value=json_encode(CommunityForumEditorConfig::resolve($input),JSON_UNESCAPED_UNICODE);$s=$cx->prepare('INSERT INTO forum_setting(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');$s->bind_param('ssi',$key,$value,$now);}
      if(!$s->execute())throw new RuntimeException($s->error);$s->close();$notice='Editor und Inhalte gespeichert.';
    } elseif ($action==='save-forum-smiley') {
      $id=max(0,(int)($_POST['smiley_id']??0));$name=trim(mb_substr((string)($_POST['name']??''),0,80));$code=trim((string)($_POST['text_code']??''));$category=trim(mb_substr((string)($_POST['category']??'Community'),0,80));$sort=(int)($_POST['sort_order']??0);$active=!empty($_POST['active'])?1:0;
      if($name===''||!preg_match('/^:[a-z0-9_-]{1,30}:$/i',$code))throw new RuntimeException('Name und Kürzel wie :tor: sind erforderlich.');
      $imagePath='';$animated=0;if($id){$s=$cx->prepare('SELECT image_path,is_animated FROM forum_smiley WHERE id=?');$s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();if(!$row)throw new RuntimeException('Smiley nicht gefunden.');$imagePath=$row['image_path'];$animated=(int)$row['is_animated'];}
      if(!empty($_FILES['smiley']['name'])){$f=$_FILES['smiley'];$info=@getimagesize($f['tmp_name']);$types=array(IMAGETYPE_PNG=>'png',IMAGETYPE_JPEG=>'jpg',IMAGETYPE_GIF=>'gif',IMAGETYPE_WEBP=>'webp');if($f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>1048576||!$info||!isset($types[$info[2]])||$info[0]>512||$info[1]>512)throw new RuntimeException('Smiley muss ein echtes Bild bis 1 MB und 512 × 512 Pixel sein.');
        $setting=cfaq($cx,"SELECT setting_value FROM forum_setting WHERE setting_key='editor_content'")->fetch_assoc();$cfg=CommunityForumEditorConfig::resolve(json_decode($setting['setting_value']??'',true));$animated=$info[2]===IMAGETYPE_GIF&&substr_count(file_get_contents($f['tmp_name']),"\x00\x21\xF9\x04")>1?1:0;if(!$cfg['animated']&&$animated)throw new RuntimeException('Animierte Smileys sind deaktiviert.');
        $folder=__DIR__.'/../../uploads/forum-smileys';if(!is_dir($folder)&&!mkdir($folder,0755,true))throw new RuntimeException('Smiley-Ordner fehlt.');$file=bin2hex(random_bytes(20)).'.'.$types[$info[2]];if(!move_uploaded_file($f['tmp_name'],$folder.'/'.$file))throw new RuntimeException('Upload fehlgeschlagen.');$imagePath='uploads/forum-smileys/'.$file;
      }
      if(!$imagePath)throw new RuntimeException('Bitte ein Smiley-Bild hochladen.');
      if($id){$s=$cx->prepare('UPDATE forum_smiley SET name=?,text_code=?,category=?,image_path=?,sort_order=?,active=?,is_animated=? WHERE id=?');$s->bind_param('ssssiiii',$name,$code,$category,$imagePath,$sort,$active,$animated,$id);}else{$s=$cx->prepare('INSERT INTO forum_smiley(name,text_code,category,image_path,sort_order,active,is_animated) VALUES(?,?,?,?,?,?,?)');$s->bind_param('ssssiii',$name,$code,$category,$imagePath,$sort,$active,$animated);}if(!$s->execute())throw new RuntimeException($s->error);$s->close();$notice='Community-Smiley gespeichert.';
    } elseif ($action==='save-thread-view') {
      $boardId=max(0,(int)($_POST['scope_board']??0));
      if($boardId){$found=$cx->prepare('SELECT id FROM forum_board WHERE id=?');$found->bind_param('i',$boardId);$found->execute();if(!$found->get_result()->fetch_assoc())throw new RuntimeException('Forum nicht gefunden.');$found->close();}
      $key=$boardId?'thread_view_'.$boardId:'thread_view';
      if($boardId&&!empty($_POST['inherit'])){$s=$cx->prepare('DELETE FROM forum_setting WHERE setting_key=?');$s->bind_param('s',$key);}
      else{
        $input=(array)($_POST['thread']??array());foreach(array_keys(CommunityForumThreadConfig::labels()) as $flag)$input[$flag]=!empty($input[$flag]);
        $input['enabled_reactions']=array_keys((array)($_POST['enabled_reactions']??array()));
        $value=json_encode(CommunityForumThreadConfig::resolve($input),JSON_UNESCAPED_UNICODE);
        $s=$cx->prepare('INSERT INTO forum_setting(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');$s->bind_param('ssi',$key,$value,$now);
      }
      if(!$s->execute())throw new RuntimeException($s->error);$s->close();$notice='Themen- und Beitragseinstellungen gespeichert.';
    } elseif ($action==='save-category-view') {
      $boardId=max(0,(int)($_POST['scope_board']??0));
      if($boardId){$found=$cx->prepare('SELECT id FROM forum_board WHERE id=?');$found->bind_param('i',$boardId);$found->execute();if(!$found->get_result()->fetch_assoc())throw new RuntimeException('Forum nicht gefunden.');$found->close();}
      $key=$boardId?'category_view_'.$boardId:'category_view';
      if($boardId&&!empty($_POST['inherit'])){$s=$cx->prepare('DELETE FROM forum_setting WHERE setting_key=?');$s->bind_param('s',$key);}
      else{
        $input=(array)($_POST['view']??array());foreach(array_keys(CommunityForumViewConfig::labels()) as $flag)$input[$flag]=!empty($input[$flag]);
        $input['keep_pinned']=!empty($input['keep_pinned']);$value=json_encode(CommunityForumViewConfig::sanitize($input),JSON_UNESCAPED_UNICODE);
        $s=$cx->prepare('INSERT INTO forum_setting(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');$s->bind_param('ssi',$key,$value,$now);
      }
      if(!$s->execute())throw new RuntimeException($s->error);$s->close();
      $colors=array();foreach((array)($_POST['role_colors']??array()) as $groupId=>$color)if(preg_match('/^#[0-9a-f]{6}$/i',(string)$color))$colors[(int)$groupId]=$color;
      $key='category_roles';$value=json_encode($colors);$s=$cx->prepare('INSERT INTO forum_setting(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');$s->bind_param('ssi',$key,$value,$now);if(!$s->execute())throw new RuntimeException($s->error);$s->close();
      $notice='Kategorieansicht gespeichert.';
    } elseif ($action==='save-settings') {
      foreach(array('uploads_enabled','max_upload_bytes','allowed_image_types') as $key){$value=trim((string)($_POST[$key]??''));$s=$cx->prepare('INSERT INTO forum_setting(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');$s->bind_param('ssi',$key,$value,$now);$s->execute();$s->close();}$notice='Einstellungen gespeichert.';
    }
    if ($notice !== '') {
      $actor=(int)($_SESSION['userid']??0);$reason='AdminCenter: '.$notice;
      $s=$cx->prepare('INSERT INTO forum_moderation_action(actor_user_id,action,reason,created_at) VALUES(?,?,?,?)');
      $auditAction='admin-'.$action;$s->bind_param('issi',$actor,$auditAction,$reason,$now);$s->execute();$s->close();
    }
  }
} catch(Throwable $e){$error=$e->getMessage();}
$tables=cfaq($cx,"SHOW TABLES LIKE 'forum_group'");if(!$tables->num_rows){echo '<div class="alert alert-warning"><b>Migration 202610010002 fehlt.</b> Bitte zuerst unter Datenbank-Migrationen ausführen.</div>';return;}
$categories=cfaq($cx,'SELECT * FROM forum_category ORDER BY sort_order,id')->fetch_all(MYSQLI_ASSOC);
$boards=cfaq($cx,'SELECT B.*,C.title category_title FROM forum_board B JOIN forum_category C ON C.id=B.category_id ORDER BY C.sort_order,B.sort_order,B.id')->fetch_all(MYSQLI_ASSOC);
$groups=cfaq($cx,'SELECT * FROM forum_group ORDER BY sort_order,id')->fetch_all(MYSQLI_ASSOC);
$stats=array();foreach(array('Kategorien'=>'forum_category','Foren'=>'forum_board','Themen'=>'forum_thread','Beiträge'=>'forum_post','Offene Meldungen'=>'forum_report') as $label=>$table){$where=$table==='forum_report'?" WHERE status='open'":'';$stats[$label]=(int)cfaq($cx,'SELECT COUNT(*) n FROM '.cfai($cx,$table).$where)->fetch_assoc()['n'];}
$tab=(string)($_GET['tab']??'overview');$tabs=array('overview'=>'Übersicht','structure'=>'Struktur','category-view'=>'Kategorieansicht','thread-view'=>'Themen & Beiträge','permissions'=>'Berechtigungen','users'=>'Benutzer & Gruppen','content'=>'Inhalte','moderation'=>'Moderation','editor'=>'Editor & Uploads','system'=>'System & Protokoll');
echo '<style>.cfa-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:20px 0}.cfa-tabs a,.cfa-card{border:1px solid var(--ac-border);border-radius:8px}.cfa-tabs a{padding:10px 14px}.cfa-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.cfa-card{padding:16px;background:var(--ac-card);margin-bottom:14px}.cfa-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.cfa-card input,.cfa-card select,.cfa-card textarea{width:100%;box-sizing:border-box;margin:5px 0 10px}.cfa-tree{padding:12px}.cfa-structure-head,.cfa-board{display:flex;align-items:center;justify-content:space-between;gap:12px}.cfa-board{margin:9px 0 9px 28px;padding-top:7px;border-top:1px solid var(--ac-border)}.cfa-board a,.cfa-structure-head a{white-space:nowrap}</style>';
echo '<h1>Forum-Administration</h1><p>Kategorien, interne Bereiche, Rechte, Moderation, Bilder und Systemeinstellungen ohne Codeänderung verwalten.</p>';
if($notice)echo '<div class="alert alert-success">'.cfae($notice).'</div>';if($error)echo '<div class="alert alert-danger">'.cfae($error).'</div>';
echo '<nav class="cfa-tabs">';foreach($tabs as $key=>$label)echo '<a href="index.php?site=community-forum-admin&amp;tab='.$key.'">'.cfae($label).'</a>';echo '</nav>';
$csrf=cfae($_SESSION['forum_admin_csrf']);
if($tab==='category-view'){require __DIR__.'/community-forum-category-settings.inc.php';}
elseif($tab==='thread-view'){require __DIR__.'/community-forum-thread-settings.inc.php';}
elseif($tab==='overview'){echo '<div class="cfa-grid">';foreach($stats as $l=>$n)echo '<div class="cfa-card"><h3>'.cfae($l).'</h3><strong style="font-size:30px">'.$n.'</strong></div>';echo '</div><div class="cfa-card"><h3>Sicherheitsstatus</h3><p>Private und versteckte Bereiche werden serverseitig geprüft. Uploads akzeptieren ausschließlich validierte Bilddateien.</p></div>';}
elseif($tab==='structure'){
  if(RmdForumStructure::ready($db))echo '<form method="post"><input type="hidden" name="csrf" value="'.$csrf.'"><button class="btn btn-primary" name="action" value="sync-rmd-forum">Wettbewerbsforen synchronisieren</button></form>';
  $editCategory=null;$editBoard=null;$editCategoryId=(int)($_GET['edit_category']??0);$editBoardId=(int)($_GET['edit_board']??0);
  foreach($categories as $candidate)if((int)$candidate['id']===$editCategoryId)$editCategory=$candidate;
  foreach($boards as $candidate)if((int)$candidate['id']===$editBoardId)$editBoard=$candidate;
  echo '<div class="cfa-row"><section><h2>Forenstruktur</h2>';
  foreach($categories as $c){
    echo '<div class="cfa-card cfa-tree"><div class="cfa-structure-head"><span><b>'.cfae($c['title']).'</b> <small>'.cfae($c['visibility']).'</small></span><a class="btn btn-small" href="index.php?site=community-forum-admin&amp;tab=structure&amp;edit_category='.(int)$c['id'].'#category-form">Bearbeiten</a></div>';
    foreach($boards as $b)if($b['category_id']==$c['id'])echo '<div class="cfa-board"><span>↳ '.cfae($b['title']).' <small>('.cfae($b['visibility']).')</small></span><a href="index.php?site=community-forum-admin&amp;tab=structure&amp;edit_board='.(int)$b['id'].'#board-form">Bearbeiten</a></div>';
    echo '</div>';
  }
  echo '</section><section><form id="category-form" class="cfa-card" method="post"><h3>'.($editCategory?'Kategorie bearbeiten':'Kategorie anlegen').'</h3><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-category"><input type="hidden" name="id" value="'.(int)($editCategory['id']??0).'"><label>Name<input name="title" value="'.cfae($editCategory['title']??'').'" required></label><label>Beschreibung<textarea name="description">'.cfae($editCategory['description']??'').'</textarea></label><label>Sichtbarkeit<select name="visibility">';
  foreach(array('public'=>'Öffentlich','private'=>'Privat','hidden'=>'Versteckt') as $value=>$label)echo '<option value="'.$value.'"'.(($editCategory['visibility']??'public')===$value?' selected':'').'>'.$label.'</option>';
  echo '</select></label><label>Sortierung<input type="number" name="sort_order" value="'.(int)($editCategory['sort_order']??50).'"></label><input type="hidden" name="active" value="1"><button class="btn btn-primary">'.($editCategory?'Änderungen speichern':'Kategorie speichern').'</button> '.($editCategory?'<a class="btn" href="index.php?site=community-forum-admin&amp;tab=structure">Abbrechen</a>':'').'</form>';
  echo '<form id="board-form" class="cfa-card" method="post"><h3>'.($editBoard?'Forum bearbeiten':'Forum / Unterforum anlegen').'</h3><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-board"><input type="hidden" name="id" value="'.(int)($editBoard['id']??0).'"><label>Kategorie<select name="category_id">';
  foreach($categories as $c)echo '<option value="'.$c['id'].'"'.((int)($editBoard['category_id']??0)===(int)$c['id']?' selected':'').'>'.cfae($c['title']).'</option>';
  echo '</select></label><label>Übergeordnetes Forum<select name="parent_id"><option value="0">Kein Unterforum</option>';
  foreach($boards as $b)if(!$editBoard||$b['id']!=$editBoard['id'])echo '<option value="'.$b['id'].'"'.((int)($editBoard['parent_id']??0)===(int)$b['id']?' selected':'').'>'.cfae($b['title']).'</option>';
  echo '</select></label><label>Name<input name="title" value="'.cfae($editBoard['title']??'').'" required></label><label>Beschreibung<textarea name="description">'.cfae($editBoard['description']??'').'</textarea></label><label>Sichtbarkeit<select name="visibility">';
  foreach(array('public'=>'Öffentlich','private'=>'Privat','hidden'=>'Versteckt') as $value=>$label)echo '<option value="'.$value.'"'.(($editBoard['visibility']??'public')===$value?' selected':'').'>'.$label.'</option>';
  echo '</select></label><label><input type="checkbox" name="upload_enabled" value="1"'.((!$editBoard||(int)$editBoard['upload_enabled'])?' checked':'').'> Bilder erlauben</label><label><input type="checkbox" name="read_only" value="1"'.(($editBoard&&(int)$editBoard['read_only'])?' checked':'').'> Nur lesen</label><label>Sortierung<input type="number" name="sort_order" value="'.(int)($editBoard['sort_order']??50).'"></label><button class="btn btn-primary">'.($editBoard?'Änderungen speichern':'Forum speichern').'</button> '.($editBoard?'<a class="btn" href="index.php?site=community-forum-admin&amp;tab=structure">Abbrechen</a>':'').'</form></section></div>';
}
elseif($tab==='permissions'){echo '<h2>Vererbbare Rechte</h2><p>„Verweigern“ hat Vorrang vor „Erlauben“, individuelle Benutzerrechte vor Gruppenrechten.</p><form class="cfa-card" method="post"><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-permission"><label>Forum<select name="board_id">';foreach($boards as $b)echo '<option value="'.$b['id'].'">'.cfae($b['title']).'</option>';echo '</select></label><label>Gruppe<select name="group_id">';foreach($groups as $g)echo '<option value="'.$g['id'].'">'.cfae($g['name']).'</option>';echo '</select></label><label>Recht<select name="permission_key">';foreach(array('view'=>'Forum sehen','read'=>'Themen lesen','create_thread'=>'Themen erstellen','reply'=>'Antworten','upload'=>'Bilder hochladen','moderate'=>'Moderieren') as $k=>$v)echo '<option value="'.$k.'">'.$v.'</option>';echo '</select></label><label>Entscheidung<select name="decision"><option value="inherit">Vererben</option><option value="allow">Erlauben</option><option value="deny">Verweigern</option></select></label><button class="btn btn-primary">Recht speichern</button></form>';}
elseif($tab==='users'){echo '<div class="cfa-row"><section><h2>Gruppen</h2>';foreach($groups as $g)echo '<div class="cfa-card"><b>'.cfae($g['name']).'</b><p>'.cfae($g['description']).'</p></div>';echo '</section><form class="cfa-card" method="post"><h3>Gruppe anlegen</h3><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-group"><input name="name" placeholder="Name" required><textarea name="description" placeholder="Beschreibung"></textarea><input type="number" name="sort_order" value="50"><button class="btn btn-primary">Speichern</button></form></div><div class="cfa-row"><form class="cfa-card" method="post"><h3>Benutzergruppe zuweisen</h3><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="assign-group"><select name="group_id">';foreach($groups as $g)echo '<option value="'.$g['id'].'">'.cfae($g['name']).'</option>';echo '</select><input type="number" name="user_id" min="1" placeholder="Benutzer-ID" required><label><input type="checkbox" name="remove" value="1"> Zuordnung entfernen</label><button class="btn btn-primary">Übernehmen</button></form><form class="cfa-card" method="post"><h3>Bereichsmoderator zuweisen</h3><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-moderator"><select name="board_id">';foreach($boards as $b)echo '<option value="'.$b['id'].'">'.cfae($b['title']).'</option>';echo '</select><input type="number" name="user_id" min="1" placeholder="Benutzer-ID" required><label><input type="checkbox" name="remove" value="1"> Zuweisung entfernen</label><button class="btn btn-primary">Übernehmen</button></form></div>';}
elseif($tab==='editor'){require __DIR__.'/community-forum-editor-settings.inc.php';}
elseif($tab==='moderation'){echo '<h2>Moderationszentrum</h2>'; $r=cfaq($cx,"SELECT R.*,U.nick reporter FROM forum_report R JOIN user U ON U.id=R.reporter_user_id ORDER BY R.id DESC LIMIT 100");while($x=$r->fetch_assoc())echo '<div class="cfa-card"><b>#'.(int)$x['id'].' · '.cfae($x['reason']).'</b><p>'.cfae($x['detail']).'</p><small>'.cfae($x['status']).' · '.cfae($x['reporter']).'</small></div>';}
elseif($tab==='content'){echo '<h2>Inhalte</h2><div class="cfa-grid">';foreach(array('Themen'=>'forum_thread','Beiträge'=>'forum_post','Anhänge'=>'forum_attachment','Archivierte Themen'=>'forum_thread') as $l=>$t)echo '<div class="cfa-card"><h3>'.cfae($l).'</h3><p>Zentrale Verwaltung, Suche und Moderation der '.cfae($l).'.</p></div>';echo '</div>';}
else{echo '<h2>System & Protokoll</h2><div class="cfa-card"><h3>Audit-Protokoll</h3>'; $r=cfaq($cx,'SELECT * FROM forum_moderation_action ORDER BY id DESC LIMIT 100');while($x=$r->fetch_assoc())echo '<p><b>'.cfae($x['action']).'</b> · '.date('d.m.Y H:i',(int)$x['created_at']).' · '.cfae($x['reason']).'</p>';echo '<p>Alle Struktur- und Rechteänderungen erfolgen per POST mit CSRF-Schutz.</p></div>';}
