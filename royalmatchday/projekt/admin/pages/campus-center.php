<?php

if (empty($admin['r_admin'])) {
    echo createErrorMessage(getMessage('alert_error_title'),getMessage('error_access_denied'),true);
    return;
}
$db=DbConnection::getInstance();
$adminToken=$_SESSION['admin_campus_v3_token'] ??= bin2hex(random_bytes(32));
$club=max(0,(int)($_REQUEST['club_id'] ?? 0));
$building=max(0,(int)($_REQUEST['building_id'] ?? 0));
$section=(string)($_REQUEST['section'] ?? 'catalog');
$canWrite=empty($admin['r_demo']);
$e=static fn($s)=>escapeOutput((string)$s);
$field=static fn($name,$label,$value,$type='text')=>'<label>'.escapeOutput($label).'<br><input type="'.$type.'" name="'.$name.'" value="'.escapeOutput((string)$value).'"></label>';
$check=static fn($name,$label,$value)=>'<label class="checkbox"><input type="checkbox" name="'.$name.'" value="1" '.(!empty($value)?'checked':'').'>'.escapeOutput($label).'</label>';
$secret='<input type="hidden" name="campus_admin_token" value="'.$e($adminToken).'">';
$navigation=['catalog'=>'Gebäudekatalog','categories'=>'Kategorien','stages'=>'Gebäudestufen','synergies'=>'Synergien','clubs'=>'Vereinsstandorte und Bilder','projects'=>'Bauprojekte und Historie'];
echo '<h1>Vereinsgelände 3.0</h1>';
if (!CampusCenterService::ready($db)) {
    echo '<p>Bitte führe im AdminCenter zuerst die Migration 202611250004 aus.</p>';
    return;
}
$extended=CampusFacilityOperations::ready($db);
if (!$extended) unset($navigation['synergies']);
echo '<div class="well">';
foreach ($navigation as $key=>$label) echo '<a class="btn" href="?site=campus-center&amp;section='.$key.'">'.$e($label).'</a> ';
echo '<a class="btn" href="?site=all_settings">Punkte, Limits und Bonusgrenzen</a> <a class="btn" href="?site=manage&amp;entity=stadiumbuilding">Kosten, Bauzeit und Gebäudeeffekte</a>';
echo '</div>';
if ($_SERVER['REQUEST_METHOD']==='POST' && $canWrite) {
    try {
        $submitted=$_POST['campus_admin_token'] ?? '';
        if (!is_string($submitted) || !hash_equals($adminToken,$submitted)) throw new RuntimeException('Bitte öffne das Formular erneut.');
        $op=(string)($_POST['operation'] ?? '');
        $code=static function($input,int $max): string {
            $value=CampusCenterMedia::line($input,$max,true);
            if (!preg_match('/^[a-z][a-z0-9_]*$/D',$value)) throw new RuntimeException('Der Schlüssel darf nur Kleinbuchstaben, Zahlen und Unterstriche enthalten.');
            return $value;
        };
        $num=static fn($key,$min,$max)=>CampusCenterMedia::integer($_POST[$key] ?? 0,$min,$max,$key);
        $asset=static function($input): string {
            $value=CampusCenterMedia::line($input,180);
            if ($value && (!preg_match('~^img/[a-zA-Z0-9_/-]+[.](?:png|jpe?g|webp)$~iD',$value) ||
                !is_file(BASE_FOLDER.'/'.$value))) throw new RuntimeException('Bitte wähle eine vorhandene statische Bilddatei unter img.');
            return $value;
        };
        if ($op==='site' || $op==='moderate') {
            $db->connection->begin_transaction();
            try {
                CampusCenterService::lockClub($db,$club);
                if ($op==='site') CampusCenterMedia::saveSite($db,$club,$_POST,true);
                else $db->queryDelete('campus_v3_media','club_id=%d AND id=%d',[$club,$num('image_id',1,PHP_INT_MAX)]);
                $db->connection->commit();
            } catch (Throwable $error) {$db->connection->rollback();throw $error;}
        } elseif ($op==='synergy' && $extended) {
            $source=$code($_POST['source'] ?? '',32);
            $target=$code($_POST['target'] ?? '',32);
            $effect=$code($_POST['effect'] ?? '',24);
            $types=CampusCenterService::typeSettings($db);
            if ($source===$target || !isset($types[$source],$types[$target]) && !($target==='stadium' && isset($types[$source])) && !($source==='vip' && isset($types[$target]))
                || !isset((CampusFacilityOperations::EFFECTS+['demand'=>'Nachfrage'])[$effect])) {
                throw new RuntimeException('Bitte prüfe die Gebäude und die Art der Synergie.');
            }
            $value=$num('value',0,3500);
            $enabled=isset($_POST['enabled']) ? 1 : 0;
            $stmt=$db->connection->prepare('INSERT INTO campus_facility_synergy VALUES(?,?,?,?,?)
                ON DUPLICATE KEY UPDATE value=VALUES(value),enabled=VALUES(enabled)');
            $stmt->bind_param('sssii',$source,$target,$effect,$value,$enabled);
            $stmt->execute();
        } elseif ($op==='correct' && $extended) {
            $key=$code($_POST['code'] ?? '',32);
            CampusFacilityOperations::correctLevel($db,$club,$key,$num('level',0,5),getNowAsTimestamp());
        } elseif ($op==='stage') {
            $exists=CampusCenterService::rows($db,"SELECT id FROM stadiumbuilding WHERE id=$building");
            if (!$exists) throw new RuntimeException('Die Gebäudestufe wurde nicht gefunden.');
            $points=($_POST['points'] ?? '')==='' ? null : $num('points',0,100000);
            $upkeep=($_POST['upkeep'] ?? '')==='' ? null : $num('upkeep',0,100000000);
            $picture=$asset($_POST['asset'] ?? '');
            $rules=[];
            if ($extended && isset($_POST['rule_title'])) {
                $title=CampusCenterMedia::line($_POST['rule_title'],100,true);
                $ruleCost=$num('rule_cost',0,100000000);
                $days=$num('rule_days',1,365);
                $capacity=$num('capacity',0,1000000);
                $demand=$num('demand',0,10000);
                $variable=$num('variable_cost',0,10000);
                $price=$num('unit_price',0,20000);
                $rules=CampusCenterService::rows($db,"SELECT building_id FROM campus_facility_rule WHERE building_id=$building");
                if (!$rules) throw new RuntimeException('Für diese Stufe sind keine Betriebsregeln vorhanden.');
                $effects=[];
                foreach (CampusFacilityOperations::EFFECTS as $key=>$label) {
                    $effect=$num('effect_'.$key,0,10000);
                    if ($effect) $effects[$key]=$effect;
                }
                $json=json_encode((object)$effects,JSON_THROW_ON_ERROR);
            }
            $db->connection->begin_transaction();
            try {
            $stmt=$db->connection->prepare('INSERT INTO campus_v3_stage (building_id,points,upkeep,asset) VALUES(?,?,?,?)
                ON DUPLICATE KEY UPDATE points=VALUES(points),upkeep=VALUES(upkeep),asset=VALUES(asset)');
            $stmt->bind_param('iiis',$building,$points,$upkeep,$picture);
            $stmt->execute();
            $stmt->close();
                if ($rules) {
                    $stmt=$db->connection->prepare('UPDATE campus_facility_rule SET title=?,cost=?,days=?,capacity=?,demand=?,variable_cost=?,price=?,effects=? WHERE building_id=?');
                    $stmt->bind_param('siiiiiisi',$title,$ruleCost,$days,$capacity,$demand,$variable,$price,$json,$building);
                    $stmt->execute();
                }
                $db->connection->commit();
            } catch (Throwable $error) {
                $db->connection->rollback();
                throw $error;
            }
        } elseif ($op==='category') {
            $key=$code($_POST['code'] ?? '',24);
            $label=CampusCenterMedia::line($_POST['label'] ?? '',100,true);
            $sort=$num('sort_order',0,9999);
            $stmt=$db->connection->prepare('INSERT INTO campus_v3_category VALUES(?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label),sort_order=VALUES(sort_order)');
            $stmt->bind_param('ssi',$key,$label,$sort);
            $stmt->execute();
            $stmt->close();
        } elseif ($op==='type') {
            $key=$code($_POST['code'] ?? '',32);
            $category=$code($_POST['category'] ?? '',24);
            $profile=$code($_POST['profile'] ?? '',16);
            if (!isset(CampusCenterService::categories($db)[$category]) || !isset(CampusCenterService::AXES[$profile])) throw new RuntimeException('Bitte prüfe Kategorie und Profilwert.');
            $name=CampusCenterMedia::line($_POST['label'] ?? '',100,true);
            $unlock=$num('unlock_level',1,$extended ? 20 : 10);
            $sort=$num('sort_order',0,9999);
            $active=!empty($_POST['active'])?1:0;
            $public=!empty($_POST['public'])?1:0;
            $infra=$num('infrastructure',0,10000);
            $cost=$num('upkeep',0,100000000);
            $picture=$asset($_POST['asset'] ?? '');
            $allowImages=!empty($_POST['allow_images'])?1:0;
            $allowUpgrades=!empty($_POST['allow_upgrades'])?1:0;
            $stmt=$db->connection->prepare('INSERT INTO campus_v3_type
                (code,category,label,unlock_level,sort_order,active,public,infrastructure,upkeep,profile,asset,allow_images,allow_upgrades)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE category=VALUES(category),label=VALUES(label),unlock_level=VALUES(unlock_level),
                sort_order=VALUES(sort_order),active=VALUES(active),public=VALUES(public),infrastructure=VALUES(infrastructure),
                upkeep=VALUES(upkeep),profile=VALUES(profile),asset=VALUES(asset),allow_images=VALUES(allow_images),allow_upgrades=VALUES(allow_upgrades)');
            $stmt->bind_param('sssiiiiiissii',$key,$category,$name,$unlock,$sort,$active,$public,$infra,$cost,$profile,$picture,$allowImages,$allowUpgrades);
            $stmt->execute();
            $stmt->close();
        }
        echo '<p class="alert alert-success">Gespeichert.</p>';
    } catch (RuntimeException $error) {
        echo '<p class="alert alert-error">'.$e($error->getMessage()).'</p>';
    }
}
$baseUrl='?site=campus-center&amp;section='.$e($section);
$open=static fn($op)=>'<form method="post" action="'.$baseUrl.'" class="well">'.$secret.'<input type="hidden" name="operation" value="'.$op.'">';
$save='<button class="btn btn-primary" type="submit">Speichern</button></form>';
if ($section==='catalog') {
    $types=CampusCenterService::typeSettings($db);
    $key=(string)($_GET['type'] ?? $_POST['code'] ?? '');
    $item=$types[$key] ?? ['category'=>'sport','unlock_level'=>1,'sort_order'=>100,'active'=>1,'public'=>1,'infrastructure'=>30,'upkeep'=>0,'profile'=>'infra','asset'=>'','label'=>''];
    echo '<div class="well"><a class="btn" href="'.$baseUrl.'">Neuer Gebäudetyp</a> ';
    foreach ($types as $code=>$value) echo '<a class="btn" href="'.$baseUrl.'&amp;type='.$e($code).'">'.$e($value['label']).'</a> ';
    echo '</div>';
    if ($canWrite) {
        echo $open('type').$field('code','Schlüssel (Infrastrukturbereich im Gebäudekatalog)',$key).$field('label','Bezeichnung',$item['label']);
        foreach (['category'=>CampusCenterService::categories($db),'profile'=>CampusCenterService::AXES] as $name=>$labels) {
            echo '<label>'.$e($name==='category'?'Kategorie':'Entwicklungswert').'<br><select name="'.$name.'">';
            foreach ($labels as $value=>$label) echo '<option value="'.$e($value).'"'.($item[$name]===$value?' selected':'').'>'.$e($label).'</option>';
            echo '</select></label>';
        }
        foreach (['unlock_level'=>'Freischaltung ab Geländestufe','sort_order'=>'Sortierung','infrastructure'=>'Infrastruktur je Stufe','upkeep'=>'Unterhalt je Stufe'] as $f=>$label) echo $field($f,$label,$item[$f],'number');
        echo $field('asset','Statischer Bildpfad',$item['asset']).$check('active','Aktiv für neue Aufträge',$item['active']).$check('public','Öffentlich sichtbar',$item['public']).$check('allow_images','Individuelle Bilder erlauben',$item['allow_images'] ?? 1).$check('allow_upgrades','Ausbau erlauben',$item['allow_upgrades'] ?? 1).$save;
        echo '<p>Die regulären Stufen werden unter Gebäudestufen verwaltet. Für historische Sondergebäude sind Definitionen im bestehenden Gebäudekatalog hinterlegt.</p>';
    }
} elseif ($section==='categories') {
    $rows=CampusCenterService::rows($db,'SELECT * FROM campus_v3_category ORDER BY sort_order');
    echo '<table class="table"><thead><tr><th>Schlüssel</th><th>Bezeichnung</th><th>Sortierung</th></tr></thead><tbody>';
    foreach ($rows as $row) echo '<tr><td>'.$e($row['code']).'</td><td>'.$e($row['label']).'</td><td>'.(int)$row['sort_order'].'</td></tr>';
    echo '</tbody></table>';
    if ($canWrite) echo $open('category').$field('code','Schlüssel','').$field('label','Bezeichnung','').$field('sort_order','Sortierung',50,'number').$save;
} elseif ($section==='stages') {
    echo '<form method="get"><input type="hidden" name="site" value="campus-center"><input type="hidden" name="section" value="stages"><label>Gebäudestufe <select name="building_id">';
    foreach(CampusCenterService::rows($db,'SELECT id,name FROM stadiumbuilding ORDER BY name') as $item) {
        echo '<option value="'.(int)$item['id'].'"'.($building==(int)$item['id']?' selected':'').'>'.$e(CampusCenterService::label($item['name'])).' (#'.(int)$item['id'].')</option>';
    }
    echo '</select></label><button class="btn">Öffnen</button></form>';
    if ($building && $canWrite) {
        $stage=CampusCenterService::rows($db,"SELECT * FROM campus_v3_stage WHERE building_id=$building")[0] ?? [];
        echo $open('stage').'<input type="hidden" name="building_id" value="'.$building.'">'.
            $field('points','Infrastrukturpunkte dieser Stufe (optional)',$stage['points'] ?? '','number').
            $field('upkeep','Saisonunterhalt dieser Stufe (optional)',$stage['upkeep'] ?? '','number').
            $field('asset','Entwicklungsbild dieser Stufe',$stage['asset'] ?? '');
        $rule=$extended ? (CampusCenterService::rows($db,"SELECT * FROM campus_facility_rule WHERE building_id=$building")[0] ?? []) : [];
        if ($rule) {
            echo '<h3>Betriebsregeln</h3>'.$field('rule_title','Stufenname',$rule['title']);
            foreach (['rule_cost'=>['Baukosten','cost'],'rule_days'=>['Bauzeit in Tagen','days'],'capacity'=>['Kapazität','capacity'],
                'demand'=>['Nachfrage in Basispunkten','demand'],'variable_cost'=>['Variable Kosten in Basispunkten','variable_cost'],
                'unit_price'=>['Standardpreis bzw. Kosten je Belegung','price']] as $key=>[$label,$column]) {
                echo $field($key,$label,$rule[$column],'number');
            }
            $values=json_decode($rule['effects'],true,512,JSON_THROW_ON_ERROR);
            echo '<details><summary>Effekte in Basispunkten (100 = 1 %)</summary>';
            foreach (CampusFacilityOperations::EFFECTS as $key=>$label) echo $field('effect_'.$key,$label,$values[$key] ?? 0,'number');
            echo '</details>';
        }
        echo $save;
    }
} elseif ($section==='synergies' && $extended) {
    $labels=array_column(CampusCenterService::typeSettings($db),'label','code')+['stadium'=>'Stadion','vip'=>'VIP-Logen'];
    foreach ([...CampusFacilityOperations::synergies($db),['source'=>'','target'=>'','effect'=>'demand','value'=>0,'enabled'=>1]] as $row) {
        if (!$canWrite) {
            if ($row['source']) echo '<p>'.$e($row['source']).' + '.$e($row['target']).' · '.$e($row['effect']).' · '.(int)$row['value'].'</p>';
            continue;
        }
        echo $open('synergy');
        foreach (['source'=>['Voraussetzung',$labels],'target'=>['Zielgebäude',$labels],
            'effect'=>['Effekt',CampusFacilityOperations::EFFECTS+['demand'=>'Nachfrage']]] as $fieldName=>[$label,$options]) {
            echo '<label>'.$e($label).' <select name="'.$fieldName.'" required><option value="">Bitte wählen</option>';
            foreach ($options as $value=>$name) echo '<option value="'.$e($value).'"'.($row[$fieldName]===$value?' selected':'').'>'.$e($name).'</option>';
            echo '</select></label> ';
        }
        echo $field('value','Maximum in Basispunkten',$row['value'],'number').$check('enabled','Synergie aktiv',$row['enabled']).$save;
    }
} else {
    echo '<form method="get"><input type="hidden" name="site" value="campus-center"><input type="hidden" name="section" value="'.$e($section).'">'.$field('club_id','Vereins-ID',$club ?: '','number').'<button class="btn">Verein öffnen</button></form>';
    if (!$club) return;
    $name=CampusCenterService::rows($db,"SELECT name FROM verein WHERE id=$club")[0]['name'] ?? '';
    if (!$name) return;
    echo '<h2>'.$e($name).'</h2>';
    $clubField='<input type="hidden" name="club_id" value="'.$club.'">';
    if ($section==='clubs') {
        foreach ([...CampusCenterMedia::sites($db,$club,false),['id'=>0,'name'=>'','place'=>'','description'=>'','type'=>'club','public'=>0,'admin_image'=>'']] as $site) {
            if (!$canWrite) {echo '<p>'.$e($site['name']).'</p>';continue;}
            echo $open('site').$clubField.'<input type="hidden" name="site_id" value="'.(int)$site['id'].'"><h3>'.$e($site['name'] ?: 'Offiziellen Standort anlegen').'</h3>';
            echo $field('name','Name',$site['name']).$field('place','Ort',$site['place']).$field('description','Beschreibung',$site['description']).'<label>Standortart<br><select name="site_type">';
            foreach (CampusCenterService::SITE_TYPES as $key=>$label) echo '<option value="'.$e($key).'"'.($site['type']===$key?' selected':'').'>'.$e($label).'</option>';
            echo '</select></label>'.$field('admin_image','Offizieller Bildpfad',$site['admin_image']).$check('public','Öffentlich',$site['public']).$save;
        }
        echo '<h3>Bildmoderation</h3>';
        foreach (CampusCenterMedia::media($db,$club,false) as $photo) {
            if ($canWrite) echo $open('moderate').$clubField.'<input type="hidden" name="image_id" value="'.(int)$photo['id'].'">';
            echo '<strong>'.$e($photo['title']).'</strong> · '.$e($photo['site_name']).' <a href="?site=campus-center&amp;section=clubs&amp;club_id='.$club.'&amp;preview='.(int)$photo['id'].'">Vorschau</a> ';
            if ($canWrite) echo '<button class="btn btn-danger" type="submit" onclick="return confirm(\'Dieses Bild entfernen?\')">Bild entfernen</button></form>';
            if ((int)($_GET['preview'] ?? 0)===(int)$photo['id']) {
                $id=(int)$photo['id'];
                $thumb=CampusCenterService::rows($db,"SELECT thumb FROM campus_v3_media WHERE id=$id AND club_id=$club")[0]['thumb'] ?? '';
                if ($thumb) echo '<img width="300" alt="" src="data:image/webp;base64,'.base64_encode($thumb).'">';
            }
        }
    } else {
        $catalog=CampusCenterService::catalog($db,$club,getNowAsTimestamp());
        if ($extended && $canWrite) {
            echo '<h3>Vereinsstufe korrigieren</h3>'.$open('correct').$clubField.'<label>Einrichtung <select name="code">';
            foreach ($catalog['cards'] as $card) if ($card['managed']) {
                echo '<option value="'.$e($card['code']).'">'.$e($card['label']).' · Stufe '.$card['current'].'</option>';
            }
            echo '</select></label>'.$field('level','Zielstufe (0 bis 5)',0,'number').$save;
        }
        foreach ($catalog['projects'] as $project) echo '<p>'.$e($project['label']).' · Stufe '.(int)$project['level'].' · '.date('d.m.Y',(int)$project['end']).'</p>';
        echo '<h3>Letzte Ereignisse</h3>';
        $rows=CampusCenterService::rows($db,"SELECT type,event,level,cost,happened FROM campus_v3_history WHERE club_id=$club ORDER BY happened DESC,id DESC LIMIT 100");
        foreach ($rows as $row) echo '<p>'.date('d.m.Y',(int)$row['happened']).' · '.$e($row['type']).' · '.$e($row['event']).' · Stufe '.(int)$row['level'].' · '.(int)$row['cost'].'</p>';
    }
}

