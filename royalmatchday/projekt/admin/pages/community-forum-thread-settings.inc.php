<?php
if(!isset($admin['r_admin'])||!$admin['r_admin'])return;
$scope=max(0,(int)($_GET['scope_board']??$_POST['scope_board']??0));$settings=array();
$result=cfaq($cx,"SELECT setting_key,setting_value FROM forum_setting WHERE setting_key='thread_view' OR setting_key LIKE 'thread_view_%'");
while($row=$result->fetch_assoc())$settings[$row['setting_key']]=json_decode($row['setting_value'],true);
$config=CommunityForumThreadConfig::resolve($settings['thread_view']??array());
if($scope)$config=CommunityForumThreadConfig::resolve($settings['thread_view_'.$scope]??array(),$config);
echo '<h2>Themen &amp; Beiträge</h2><p>Darstellung, Reaktionen und Editor innerhalb des bestehenden Forums. Schreib- und Moderationsrechte werden weiterhin separat geprüft.</p>';
echo '<form method="get" class="cfa-card"><input type="hidden" name="site" value="community-forum-admin"><input type="hidden" name="tab" value="thread-view"><label>Geltungsbereich<select name="scope_board"><option value="0">Globale Vorgaben</option>';
foreach($boards as $board)echo '<option value="'.(int)$board['id'].'"'.($scope===(int)$board['id']?' selected':'').'>'.cfae($board['category_title'].' › '.$board['title']).'</option>';
echo '</select></label><button class="btn">Einstellungen laden</button></form>';
echo '<form method="post" class="cfa-card"><input type="hidden" name="csrf" value="'.$csrf.'"><input type="hidden" name="action" value="save-thread-view"><input type="hidden" name="scope_board" value="'.$scope.'"><h3>Anzeige &amp; Funktionen</h3><div class="cfa-grid">';
foreach(CommunityForumThreadConfig::labels() as $key=>$label)echo '<label><input style="width:auto" type="checkbox" name="thread['.$key.']" value="1"'.($config[$key]?' checked':'').'> '.cfae($label).'</label>';
echo '</div><h3>Beiträge pro Seite</h3><select name="thread[per_page]">';
foreach(array(10,15,20,30,50) as $number)echo '<option'.($config['per_page']===$number?' selected':'').'>'.$number.'</option>';
echo '</select><h3>Verfügbare Reaktionen</h3><div class="cfa-grid">';
foreach(array('like'=>'👍 Gefällt mir','heart'=>'❤️ Liebe','laugh'=>'😂 Lustig','fire'=>'🔥 Stark','helpful'=>'💡 Hilfreich') as $key=>$label)echo '<label><input style="width:auto" type="checkbox" name="enabled_reactions['.$key.']" value="1"'.(in_array($key,$config['enabled_reactions'],true)?' checked':'').'> '.cfae($label).'</label>';
echo '</div><h3>Editor, Bearbeitung &amp; Anti-Spam</h3><div class="cfa-grid">';
foreach(array('max_length'=>array('Maximale Beitragslänge',100,20000),'edit_minutes'=>array('Eigene Beiträge bearbeiten: Minuten',0,10080),
 'min_interval'=>array('Mindestabstand zwischen Beiträgen: Sekunden',0,600),'new_user_days'=>array('Neue Manager: Tage seit Registrierung',0,365),
 'new_user_interval'=>array('Mindestabstand für neue Manager: Sekunden',0,3600),'max_upload_bytes'=>array('Maximale Bildgröße: Bytes',102400,15728640)) as $key=>$field)
 echo '<label>'.cfae($field[0]).'<input type="number" name="thread['.$key.']" min="'.$field[1].'" max="'.$field[2].'" value="'.(int)$config[$key].'"></label>';
echo '<label>Erlaubte echte Bildtypen<input name="thread[image_types]" value="'.cfae($config['image_types']).'" placeholder="jpg,jpeg,png,gif,webp"></label></div><p>Die globale Upload-Grenze und Upload-Berechtigungen gelten zusätzlich. Allgemeine Dateianhänge wie PDF/ZIP sind über diese Bildpipeline nicht freigegeben. Erwähnungen werden als Text unterstützt; eine automatische Erwähnungsbenachrichtigung ist eine spätere Erweiterung.</p>';
if($scope)echo '<label><input style="width:auto" type="checkbox" name="inherit" value="1"> Eigene Einstellungen entfernen und globale Vorgaben übernehmen</label>';
echo '<button class="btn btn-primary">Themen &amp; Beiträge speichern</button></form><p>Eine aktive Reaktion pro Manager und Beitrag. Beim Ausblenden bleiben Beitragstext und Dateien erhalten; frühere, bereits dauerhaft überschriebene Texte lassen sich dadurch nicht nachträglich rekonstruieren.</p>';
