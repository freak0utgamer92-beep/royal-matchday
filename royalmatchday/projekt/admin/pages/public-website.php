<?php
if (!defined('BASE_FOLDER')) exit;
if (empty($admin['r_admin'])) {
    echo createErrorMessage(getMessage('alert_error_title'),getMessage('error_access_denied'),true);
    return;
}
require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
$siteCms = new PublicWebsiteService($db,$website);
require_once BASE_FOLDER.'/classes/services/PublicWebsiteTransfer.class.php';
require_once BASE_FOLDER.'/classes/services/PublicWebsiteRoadmap.class.php';
$roadmap = new PublicWebsiteRoadmap($db,$siteCms);
$roadmapAttempt = null;
$featureCenter=new PublicFeatureCenter($siteCms);
$esc = [PublicWebsiteService::class,'escape'];
$tabs = ['home'=>'Startseite','posts'=>'Beiträge','authors'=>'Autoren','media'=>'Medienbibliothek','features'=>'Features',
    'faq'=>'FAQ','navigation'=>'Navigation','stats'=>'Statistiken','roadmap'=>'Entwicklungsroadmap','project'=>'Projekt & Registrierung','links'=>'Einstellungen'];
$section = (string) ($_GET['section'] ?? 'home');
if (!isset($tabs[$section])) $section = 'home';
$base = '?site=public-website';
$url = static fn($section,$extra=[]) => $base.'&'.http_build_query(['section'=>$section]+$extra);
$token = $_SESSION['public_website_token'] ??= bin2hex(random_bytes(32));
$csrf = '<input type="hidden" name="public_website_token" value="'.$esc($token).'">';
$writable = empty($admin['r_demo']);

if (!$siteCms->ready()) {
    echo '<p>Bitte im AdminCenter die Migration 202611260003 ausführen.</p>';
    return;
}
$settings = $siteCms->settings();
$defaults = require BASE_FOLDER.'/content/public-website-defaults.php';
$defaults['stats'] += $defaults['extra_stats'];
$homeModules = ['hero'=>'Hero / Projektvorstellung','project'=>'Projektstatus','stats'=>'Statistiken','clubs'=>'Freie Vereine',
    'news'=>'Projektneuigkeiten','features'=>'Features','roadmap'=>'Entwicklungsroadmap',
    'interest'=>'Interessentenliste','community'=>'Community','faq'=>'FAQ'];
$types = ['Titelbilder','Screenshots','Projektgrafiken'];
$preview = null;
$feedback = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!$writable || !is_string($_POST['public_website_token'] ?? null)
            || !hash_equals($token,$_POST['public_website_token'])) throw new RuntimeException('Fehlende Formularbestätigung oder Schreibberechtigung.');
        if ($section==='roadmap') {
            $roadmapAttempt = [
                'id'=>(string) ($_POST['roadmap_id'] ?? ''),
                'revision'=>(string) ($_POST['roadmap_revision'] ?? ''),
                'fields'=>(array) ($_POST['value'] ?? []),
            ];
            $entryId = $roadmap->save($roadmapAttempt['id'],$roadmapAttempt['revision'],$roadmapAttempt['fields'],(string) ($admin['name'] ?? 'AdminCenter'));
            $_SESSION['public_website_notice'] = 'Roadmap-Eintrag gespeichert.';
            header('Location: '.$url('roadmap',['entry'=>$entryId]).'#roadmap-'.$entryId);
            exit;
        } elseif ($section==='features') {
            $slug=$featureCenter->save((string)($_POST['feature_id']??''),(string)($_POST['feature_revision']??''),(array)($_POST['value']??[]));
            $_SESSION['public_website_notice']='Feature-Kategorie gespeichert.';
            header('Location: '.$url('features',['edit'=>$slug]));
            exit;
        } elseif ($section==='posts') {
            $operation = (string) ($_POST['operation'] ?? '');
            $editorId = (int) ($_SESSION['userid'] ?? 0);
            if ($operation==='import-transfer') {
                $counts = PublicWebsiteTransfer::import($siteCms,$_FILES['transfer_zip'] ?? []);
                $_SESSION['public_website_notice'] = $counts['posts'].' Beiträge, '.$counts['media'].' Bilder und '.$counts['videos'].' Videos importiert; '.$counts['skipped'].' Dubletten oder ungültige Einträge übersprungen.';
                header('Location: '.$url('posts'),true,303);
                exit;
            } elseif ($operation==='export-transfer') {
                $file = PublicWebsiteTransfer::export($siteCms);
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="royal-media-projektneuigkeiten-'.date('Y-m-d').'.zip"');
                header('Content-Length: '.filesize($file));
                header('Cache-Control: private, no-store');
                readfile($file); unlink($file); exit;
            } elseif ($operation==='import-rss') {
                $imported = PublicWebsiteWixImport::import($siteCms,$_FILES['wix_feed'] ?? [],$editorId);
                $_SESSION['public_website_notice'] = $imported.' Wix-Beiträge wurden als private Entwürfe importiert.';
                header('Location: '.$url('posts'));
                exit;
            } elseif (in_array($operation,['archive','delete','restore'],true)) {
                if ($operation==='delete' && ($_POST['confirm_delete'] ?? '')!=='1') throw new RuntimeException('Bitte bestätige das Löschen.');
                $id = max(0,(int) ($_POST['id'] ?? 0));
                $siteCms->transitionPost($id,$editorId,$operation,max(0,(int) ($_POST['revision'] ?? 0)));
                $_SESSION['public_website_notice'] = match ($operation) {
                    'restore'=>'Die Version wurde als Entwurf wiederhergestellt.',
                    'delete'=>'Der Beitrag wurde gelöscht und ist im Entwicklertagebuch nicht mehr sichtbar.',
                    'archive'=>'Der Beitrag wurde archiviert.',
                };
                header('Location: '.$url('posts',$operation==='restore'?['edit'=>$id]:[]),true,303);
                exit;
            } elseif ($operation==='preview') {
                $body = (string) ($_POST['body'] ?? '');
                if (strlen($body)>PublicWebsiteService::MAX_POST_BODY_BYTES) throw new InvalidArgumentException('Der Beitrag ist zu lang.');
                $preview = $_POST;
                $preview['body'] = PublicWebsiteService::cleanHtml($body);
            } elseif ($operation==='duplicate') {
                $copy = $_POST;
                $copy['id'] = 0;
                $copy['slug'] = rtrim(substr(trim((string) ($copy['slug'] ?? '')) ?: PublicWebsiteService::postSlug((string) ($copy['title'] ?? '')),0,130),'-').'-kopie-'.bin2hex(random_bytes(3));
                unset($copy['slug_auto']);
                $copy['featured'] = 0;
                $id = $siteCms->savePost($copy,'draft',$editorId);
            } else {
                $id = $siteCms->savePost($_POST,$operation,$editorId);
            }
            if ($preview===null) {
                if ($siteCms->tableExists('public_site_autosaves')) {
                    $siteCms->execute('DELETE FROM public_site_autosaves WHERE editor_id=? AND post_id=?',[
                        $editorId,max(0,(int) ($_POST['id'] ?? 0))]);
                }
                $_SESSION['public_website_notice'] = 'Beitrag gespeichert.';
                header('Location: '.$url('posts',['edit'=>$id]));
                exit;
            }
        } elseif ($section==='project' && ($_POST['operation'] ?? '')==='invite') {
            if (!$siteCms->tableExists('public_site_invites')) throw new RuntimeException('Bitte zuerst Migration 202611260004 ausführen.');
            $plain = bin2hex(random_bytes(16));
            $siteCms->execute("INSERT INTO public_site_invites (digest,label,expires_at,remaining) VALUES (?,?,?,?)",
                [hash('sha256',$plain),mb_substr(trim((string) ($_POST['label'] ?? '')),0,100),
                    time()+max(1,min(365,(int) ($_POST['days'] ?? 7)))*86400,max(1,min(500,(int) ($_POST['uses'] ?? 1)))]);
            $_SESSION['public_website_notice'] = 'Einladungscode (einmalige Anzeige): '.$plain;
            header('Location: '.$url('project'));
            exit;
        } elseif ($section==='media') {
            if (isset($_POST['media_id'])) {
                $imageId = max(0,(int) $_POST['media_id']);
                if (($_POST['operation'] ?? '')==='delete-media') {
                    if (empty($_POST['confirm_delete']) || $siteCms->mediaUsages($imageId,false)) {
                        throw new RuntimeException('Die Löschung muss bestätigt werden und das Bild darf nicht mehr verwendet werden.');
                    }
                    $siteCms->execute('DELETE FROM public_site_media WHERE id=?',[$imageId]);
                    if ($siteCms->tableExists('public_site_media_details')) $siteCms->execute('DELETE FROM public_site_media_details WHERE media_id=?',[$imageId]);
                } else {
                    $siteCms->execute('UPDATE public_site_media SET public=? WHERE id=?', [empty($_POST['public'])?0:1,$imageId]);
                    if ($siteCms->tableExists('public_site_media_details')) {
                        $fields = [mb_substr((string) ($_POST['alt'] ?? ''),0,180),mb_substr((string) ($_POST['description'] ?? ''),0,500),
                            max(0,min(100,(int) ($_POST['x'] ?? 50))),max(0,min(100,(int) ($_POST['y'] ?? 50)))];
                        $siteCms->execute("INSERT INTO public_site_media_details (media_id,alt_text,description,position_x,position_y) VALUES (?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE alt_text=?,description=?,position_x=?,position_y=?",[$imageId,...$fields,...$fields]);
                    }
                }
            } else {
                $siteCms->upload($_FILES['image'] ?? [],(string) ($_POST['category'] ?? ''),!empty($_POST['public']));
            }
        } else {
            $input = (array) ($_POST['value'] ?? []);
            $result = [];
            $trim = static fn($value,$length=500) => mb_substr(trim((string) $value),0,$length);
            if ($section==='home') {
                $image = PublicWebsiteService::image((string) ($input['image'] ?? ''));
                if (!$image || empty($input['headline'])) throw new InvalidArgumentException('Bitte Überschrift und ein gültiges Titelbild angeben.');
                $result = ['image'=>$image,'headline'=>$trim($input['headline'],160),
                    'intro'=>$trim($input['intro'] ?? '',500),'eyebrow'=>$trim($input['eyebrow'] ?? '',100),'modules'=>[]];
                $order = [];
                foreach (array_keys($homeModules) as $key) {
                    if (!empty($input['modules'][$key])) $order[$key] = max(0,(int) ($input['order'][$key] ?? 0));
                }
                asort($order,SORT_NUMERIC);
                $result['modules'] = array_keys($order);
                $result['module_options'] = [];
                foreach (array_keys($homeModules) as $key) {
                    $option = $input['module_options'][$key] ?? [];
                    $result['module_options'][$key] = ['title'=>$trim($option['title'] ?? '',120),
                        'description'=>$trim($option['description'] ?? '',300),'limit'=>max(0,min(60,(int) ($option['limit'] ?? 0)))];
                }
                if (($_POST['operation'] ?? '')==='reset-home') $result = $defaults['home'];
            } elseif ($section==='authors') {
                $authors = preg_split('/\R/u', (string) ($input['names'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
                foreach ($authors ?: [] as $name) {
                    $name = $trim($name,100);
                    if ($name !== '') $result[mb_strtolower($name)] = $name;
                }
                $result = array_values($result);
            } elseif (in_array($section,['navigation','stats'],true)) {
                foreach ($defaults[$section] as $key=>$fallback) {
                    if (!empty($input[$key]['visible'])) $result[$key] = $trim($input[$key]['label'] ?? '',75) ?: $fallback;
                }
            } elseif ($section==='project') {
                $mode = (string) ($input['registration'] ?? 'inherit');
                if (!isset(PublicWebsiteEnrollment::MODES[$mode])) throw new InvalidArgumentException('Ungültiger Registrierungsmodus.');
                if ($mode!=='inherit' && !$siteCms->tableExists('public_site_invites')) throw new RuntimeException('Bitte zuerst Migration 202611260004 ausführen.');
                $result = ['status'=>$trim($input['status'] ?? '',150),'version'=>$trim($input['version'] ?? '',40),
                    'launch'=>$trim($input['launch'] ?? '',100),'registration'=>$mode];
                $result['reservations'] = [];
                $zone = new DateTimeZone('Europe/Berlin');
                foreach (array_slice(preg_split('/\\R/',trim((string) ($input['reservations'] ?? ''))),0,300) as $line) {
                    if ($line==='') continue;
                    if (!preg_match('/^([1-9][0-9]*):\\s*(\\d{4}-\\d{2}-\\d{2})$/D',$line,$match)) {
                        throw new InvalidArgumentException('Reservierungen bitte im Format Vereins-ID: JJJJ-MM-TT angeben.');
                    }
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d',$match[2],$zone);
                    if (!$date || $date->format('Y-m-d')!==$match[2]) throw new InvalidArgumentException('Ein Reservierungsdatum ist ungültig.');
                    $result['reservations'][(int)$match[1]] = $date->setTime(23,59,59)->getTimestamp();
                }
                foreach (['beta_clubs','excluded_users'] as $key) {
                    $ids = preg_split('/[^0-9]+/',substr((string) ($input[$key] ?? ''),0,5000),-1,PREG_SPLIT_NO_EMPTY);
                    $result[$key] = array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
                }
            } elseif ($section==='links') {
                foreach ($defaults['links'] as $key=>$fallback) {
                    $value = $trim($input[$key] ?? '');
                    if ($key!=='status' && $value!=='' && PublicWebsiteService::url($value)==='') {
                        throw new InvalidArgumentException('Bitte eine gültige HTTP(S)-Adresse oder einen relativen Pfad angeben.');
                    }
                    $result[$key] = $value;
                }
            } elseif ($section==='faq') {
                foreach ($input as $row) {
                    if (!is_array($row)) continue;
                    $title = $trim($row[0] ?? '',150);
                    if ($title==='') continue;
                    $result[] = [$title,$trim($row[1] ?? '',1500),$trim($row[2] ?? '',60),empty($row[3]) ? 0 : 1];
                }
            }
            $siteCms->saveSettings($section,$result);
        }
        if ($preview===null) {
            $_SESSION['public_website_notice'] = 'Änderungen gespeichert.';
            header('Location: '.$url($section));
            exit;
        }
    } catch (Throwable $error) {
        $feedback = $error instanceof InvalidArgumentException || $error instanceof RuntimeException
            ? $error->getMessage() : 'Speichern fehlgeschlagen. Prüfe die Eingaben und ob die URL-Kennung bereits verwendet wird.';
    }
}
echo '<h1>Öffentliche Website &amp; Inhalte</h1>';
if (isset($_SESSION['public_website_notice'])) {
    echo '<p class="alert alert-success">'.$esc($_SESSION['public_website_notice']).'</p>';
    unset($_SESSION['public_website_notice']);
}
if ($feedback !== '') echo '<p class="alert alert-error">'.$esc($feedback).'</p>';
$input = static fn($name,$title,$value,$type='text') => '<label>'.$esc($title).'<input class="input-block-level" type="'.$type.'" name="'.$esc($name).'" value="'.$esc($value).'"></label>';
$textarea = static fn($name,$title,$value,$rows=4) => '<label class="pwa-wide">'.$esc($title).'<textarea class="input-block-level" rows="'.$rows.'" name="'.$esc($name).'">'.$esc($value).'</textarea></label>';
$checkbox = static fn($name,$title,$value) => '<label class="checkbox"><input type="checkbox" name="'.$esc($name).'" value="1" '.($value?'checked':'').'> '.$esc($title).'</label>';
$imgField = static fn($name,$title,$value) => '<label>'.$esc($title).'<input list="pw-media-options" class="input-block-level" name="'.$esc($name).'" value="'.$esc($value).'"></label>';
$media = $siteCms->rows('SELECT id,title,category,public FROM public_site_media ORDER BY id DESC');
$frontendRoot = rtrim((string) getConfig('context_root'),'/').'/';
$mediaPath = static fn($id) => '?page=public-media&id='.(int) $id;
$previewPath = static function ($path) use ($frontendRoot,$base) {
    if ($video = PublicWebsiteVideo::previewPath($path)) return $video;
    if (preg_match('/^\?page=public-media&id=([1-9][0-9]*)$/D',$path,$match)) return $base.'&preview_image='.$match[1];
    return $frontendRoot.$path;
};
echo '<div class="well">';
foreach ($tabs as $key=>$label) echo '<a class="btn '.($section===$key?'btn-primary':'').'" href="'.$esc($url($key)).'">'.$esc($label).'</a> ';
echo '</div><h2>'.$esc($tabs[$section]).'</h2>';
echo '<datalist id="pw-media-options">';
foreach ($media as $image) echo '<option value="'.$esc($mediaPath($image['id'])).'">'.$esc($image['title']).'</option>';
foreach (array_unique(array_merge([$defaults['home']['image']],array_column($defaults['features'],3))) as $path) echo '<option value="'.$esc($path).'"></option>';
echo '</datalist>';
if ($section==='posts') {
    $id = max(0,(int) ($_GET['edit'] ?? 0));
    $posts = $siteCms->posts(true,'',(bool) $id,0,$id);
    $editing = ($_GET['edit'] ?? null)!==null || $preview!==null;
    if (!$editing) {
        $totals = ['published'=>0,'draft'=>0,'scheduled'=>0];
        foreach ($posts as $post) {
            $state = $post['status']==='scheduled' && $post['publish_at']<=time() ? 'published' : $post['status'];
            $totals[$state]++;
        }
        echo '<div class="well"><strong>'.$totals['published'].'</strong> veröffentlicht · <strong>'.$totals['draft']
            .'</strong> Entwürfe · <strong>'.$totals['scheduled'].'</strong> geplant</div>';
        echo '<p><a class="btn btn-primary" href="'.$esc($url('posts',['edit'=>0])).'">+ Neuer Beitrag</a></p>';
        if ($writable) {
            echo '<div class="well"><h3>Projektneuigkeiten zwischen Servern übertragen</h3>'
                .'<p>Das ZIP enthält Beiträge mit Texten, Kategorie, Autor, Veröffentlichungszeitpunkt, Status, Sichtbarkeit, Titelbild sowie eingebetteten Bildern und Videos. Beiträge mit bereits verwendeter URL-Kennung werden übersprungen; bestehende Inhalte bleiben unangetastet.</p>'
                .'<form method="post" action="'.$esc($url('posts')).'" style="display:inline">'.$csrf.'<button class="btn" name="operation" value="export-transfer">Projektneuigkeiten exportieren (.zip)</button></form> '
                .'<details style="display:inline-block;vertical-align:top"><summary class="btn">Export-ZIP importieren</summary><form method="post" enctype="multipart/form-data" action="'.$esc($url('posts')).'">'.$csrf
                .'<label>Royal-Media-Export (.zip)<input type="file" name="transfer_zip" accept=".zip,application/zip" required></label>'
                .'<button class="btn btn-primary" name="operation" value="import-transfer">Beiträge und Medien importieren</button></form></details></div>';
        }
        if ($writable) echo '<details class="well"><summary>Wix-RSS importieren</summary><form method="post" enctype="multipart/form-data" action="'.$esc($url('posts')).'">'
            .$csrf.'<label>Gespeicherte Feed-Datei (XML)<input name="wix_feed" type="file" accept=".xml,application/xml" required></label>'
            .'<button class="btn" name="operation" value="import-rss">Als private Entwürfe importieren</button></form></details>';
        echo '<table class="table table-striped"><thead><tr><th>Titel</th><th>Kategorie</th><th>Status</th><th>Sichtbarkeit</th></tr></thead><tbody>';
        foreach ($posts as $post) {
            $state = $post['archived'] ? 'Archiviert' : ['draft'=>'Entwurf','published'=>'Veröffentlicht','scheduled'=>$post['publish_at']<=time()?'Veröffentlicht':'Geplant'][$post['status']];
            echo '<tr><td><a href="'.$esc($url('posts',['edit'=>$post['id']])).'">'.$esc($post['title']).'</a></td><td>'.$esc($post['category']).'</td><td>'.$esc($state).'</td><td>'.($post['visibility']==='private'?'Privat':'Öffentlich').'</td></tr>';
        }
        echo '</tbody></table>';
        return;
    }
    if ($id && !$posts) {
        echo '<p class="alert">Der Beitrag ist nicht mehr verfügbar.</p><p><a href="'.$esc($url('posts')).'">Zur Beitragsliste</a></p>';
        return;
    }
    $editorPosted = $_SERVER['REQUEST_METHOD']==='POST' && array_key_exists('title',$_POST);
    $post = $preview ?? ($editorPosted ? $_POST : ($id ? ($posts[0] ?? []) : []));
    if ($preview!==null) {
        echo '<div class="well"><p><strong>Vorschau</strong></p><button type="button" class="btn" data-preview-size="100%">Desktop</button> '
            .'<button type="button" class="btn" data-preview-size="390px">Mobil</button><div id="pw-article-preview" style="max-width:100%;width:100%;overflow-wrap:anywhere;margin:auto">';
        $cover = PublicWebsiteService::image((string) ($post['cover'] ?? ''));
        if ($cover) echo '<img style="width:min(100%,680px);max-height:300px;object-fit:cover" src="'.$esc($previewPath($cover)).'" alt="">';
        echo '<h2>'.$esc($post['title'] ?? '').'</h2><p>'.$esc($post['summary'] ?? '').'</p>'.PublicWebsiteService::cleanHtml($post['body'],$previewPath).'</div></div>';
    }
    echo '<form method="post" data-public-editor data-image-root="'.$esc($frontendRoot).'" action="'.$esc($url('posts',['edit'=>$id])).'">'.$csrf;
    echo '<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="published_at_edit" value="'.(int) ($post['publish_at'] ?? 0).'">';
    echo '<div class="pwa-fields pwa-post-fields">';
    echo $input('title','Beitragstitel',$post['title'] ?? '').$input('slug','URL-Kennung',$post['slug'] ?? '');
    echo '<input type="hidden" name="slug_auto" value="'.(int) (empty($post['slug']) || !empty($post['slug_auto'])).'">';
    echo '<label>Kategorie<select class="input-block-level" name="category">';
    foreach (PublicWebsiteService::categories() as $category) echo '<option '.(($post['category'] ?? 'Entwicklertagebuch')===$category?'selected':'').'>'.$esc($category).'</option>';
    echo '</select></label>';
    $adminNames = array_column($siteCms->rows("SELECT name FROM admin WHERE r_admin=1 AND COALESCE(r_demo,0)=0 ORDER BY name"),'name');
    $selectedAuthor = (string) ($post['author'] ?? '');
    $authors = [];
    foreach (array_merge(['Konzept FM'],$adminNames,$settings['authors'],[$selectedAuthor]) as $name) {
        $name = trim((string) $name);
        if ($name !== '') $authors[mb_strtolower($name)] ??= $name;
    }
    if ($selectedAuthor !== '') $authors[mb_strtolower($selectedAuthor)] = $selectedAuthor;
    echo '<div class="pwa-fields pwa-author"><label class="pwa-wide">Autor<select name="author"><option value="">Autor auswählen</option>';
    foreach ($authors as $name) echo '<option value="'.$esc($name).'" '.($name===$selectedAuthor?'selected':'').'>'.$esc($name).'</option>';
    echo '</select></label><a class="pwa-wide" href="'.$esc($url('authors')).'" target="_blank" rel="noopener">Autorennamen verwalten</a></div>';
    echo $imgField('cover','Titelbild',$post['cover'] ?? '')
        .$textarea('summary','Kurzbeschreibung',$post['summary'] ?? '').$input('forum_url','Zugehöriges Forumsthema',$post['forum_url'] ?? '');
    echo '</div><h3 id="pw-editor-label">Beitragsinhalt</h3><div class="well pwa-editor-panel">';
    if ($writable) {
    echo '<div class="pwa-editor-dock"><div class="pwa-actions" id="pwa-post-actions" role="group" aria-label="Beitragsaktionen">';
    foreach (['draft'=>'Entwurf speichern','preview'=>'Vorschau öffnen','duplicate'=>'Als Entwurf kopieren','scheduled'=>'Veröffentlichung planen','published'=>'Jetzt veröffentlichen'] as $op=>$label) {
        echo '<button class="btn '.($op==='published'?'btn-primary':'').'" type="submit" name="operation" value="'.$op.'">'.$esc($label).'</button>';
    }
    echo '</div><div class="pwa-toolbar" role="group" aria-label="Formatierung">';
    foreach (['heading'=>'Überschrift H2','heading3'=>'Überschrift H3','bold'=>'Fett','italic'=>'Kursiv','underline'=>'Unterstrichen',
        'justifyLeft'=>'Linksbündig','justifyCenter'=>'Mittig','justifyRight'=>'Rechtsbündig',
        'insertUnorderedList'=>'Liste','insertOrderedList'=>'Nummerierung','quote'=>'Zitat','link'=>'Link','image'=>'Bild aus Bibliothek','gallery'=>'Galerie per Link','table'=>'Tabelle','chart'=>'Diagramm',
        'video'=>'Video-Link','info'=>'Infobox','insertHorizontalRule'=>'Trennlinie','undo'=>'Rückgängig','redo'=>'Wiederholen'] as $command=>$label) {
        echo '<button class="btn" type="button" data-format="'.$esc($command).'">'.$esc($label).'</button> ';
    }
    echo '</div><div class="pwa-toolbar pwa-upload-toolbar" role="group" aria-label="Dateien vom Computer einfügen">';
    foreach (['body'=>'Bild hochladen','gallery'=>'Galerie hochladen','video'=>'Video hochladen','cover'=>'Titelbild hochladen'] as $kind=>$label) {
        $accept = $kind==='video' ? 'video/mp4,video/webm,.mp4,.webm' : 'image/jpeg,image/png,image/webp';
        echo '<button class="btn" type="button" data-pick-upload="'.$kind.'">'.$label.'</button>'
            .'<input type="file" hidden data-editor-upload="'.$kind.'" accept="'.$accept.'"'.($kind==='gallery'?' multiple':'').'>';
    }
    echo '</div><span role="status" data-editor-status></span></div>';
    echo '<div class="pwa-image-size" data-image-size hidden role="group" aria-label="Bildbreite">'
        .'<span>Bildbreite</span>';
    foreach ([25,50,75,100] as $width) {
        echo '<button class="btn" type="button" data-width="'.$width.'" aria-pressed="false">'.$width.' %</button>';
    }
    echo '<button class="btn" type="button" data-close-size aria-label="Bildbreite schließen">×</button></div>';
    }
    echo '<div id="pw-editor" role="textbox" aria-multiline="true" aria-labelledby="pw-editor-label" contenteditable="'.($writable?'true':'false').'">'
        .PublicWebsiteService::cleanHtml((string) ($post['body'] ?? ''),$previewPath).'</div></div>';
    echo '<input type="hidden" name="body" data-editor-body value="'.$esc($post['body'] ?? '').'">';
    echo '<div class="pwa-fields pwa-publication"><label>Sichtbarkeit<select name="visibility"><option value="public">Öffentlich</option><option value="private" '.(($post['visibility'] ?? '')==='private'?'selected':'').'>Privat</option></select></label>';
    $date = $post['publish_at'] ?? 0;
    if (is_numeric($date)) $date = (int) $date ? (new DateTimeImmutable('@'.(int) $date))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d\TH:i') : '';
    echo $input('publish_at','Veröffentlichungstermin (Europe/Berlin)',$date,'datetime-local');
    if (MailboxOperations::ready($db)) {
        $mail = MailboxNewsDeliveryService::options($db,$id);
        echo '<fieldset><legend>Automatische Postfachzustellung</legend>'
            .'<p>Öffentlich veröffentlichte Beiträge werden an diese Zielgruppe zugestellt.</p>'
            .'<label>Empfänger <select name="mail_audience">';
        foreach (['all'=>'Alle aktiven Manager dieser Spielwelt','managed'=>'Manager mit Verein','clubless'=>'Manager ohne Verein','league'=>'Bestimmte Liga','country'=>'Bestimmtes Land'] as $key=>$label) {
            echo '<option value="'.$esc($key).'"'.(($mail['target']??'all')===$key?' selected':'').'>'.$esc($label).'</option>';
        }
        echo '</select></label>'.$input('mail_target','Liga-ID oder Land',$mail['value']??'').'<label>Priorität <select name="mail_priority">';
        foreach (['info'=>'Normal','important'=>'Wichtig','critical'=>'Dringend'] as $key=>$label) {
            echo '<option value="'.$esc($key).'"'.(($mail['priority']??'info')===$key?' selected':'').'>'.$esc($label).'</option>';
        }
        echo '</select></label>';
        foreach (['bell'=>'Zusätzlich über die Glocke benachrichtigen','pin'=>'Nachricht oben anheften','ack'=>'Lesebestätigung anfordern'] as $key=>$label) {
            echo '<label><input type="checkbox" name="mail_'.$key.'"'.(!empty($mail[$key])?' checked':'').'> '.$esc($label).'</label>';
        }
        echo '</fieldset>';
    }
    echo $checkbox('featured','Auf der Startseite hervorheben',$post['featured'] ?? false);
    echo '</div>';
    if ($writable) echo '<a class="pwa-return-actions" href="#pwa-post-actions">Zu den Beitragsaktionen ↑</a>';
    echo '</form><script src="../js/public-website-editor.js?v=6" defer></script>';
    if ($id && $writable && $siteCms->tableExists('public_site_post_details')) {
        $postAction=$esc($url('posts',['edit'=>$id]));
        $postFields=$csrf.'<input type="hidden" name="id" value="'.$id.'">';
        echo '<section class="well" aria-label="Beitrag entfernen">'
            .'<form method="post" action="'.$postAction.'">'.$postFields
            .'<input type="hidden" name="operation" value="archive"><button type="submit" class="btn">Archivieren</button></form>'
            .'<form method="post" action="'.$postAction.'" data-ac-confirmation-form>'.$postFields
            .'<input type="hidden" name="operation" value="delete">'
            .'<label class="checkbox"><input type="checkbox" name="confirm_delete" value="1" required> Löschen bestätigen</label>'
            .'<button type="submit" class="btn btn-danger">Beitrag löschen</button></form></section>';
        $revisions = $siteCms->revisions($id);
        if ($revisions) {
            echo '<form class="well" method="post" action="'.$esc($url('posts',['edit'=>$id])).'">'.$csrf
                .'<input type="hidden" name="id" value="'.$id.'"><h3>Versionshistorie</h3><label>Vorherigen Stand auswählen<select name="revision">';
            foreach ($revisions as $revision) echo '<option value="'.(int)$revision['id'].'">'.$esc(date('d.m.Y H:i',$revision['saved_at']).' · '.($revision['editor'] ?? 'Redaktion')).'</option>';
            echo '</select></label><button class="btn" name="operation" value="restore">Als Entwurf wiederherstellen</button></form>';
        }
    }
    return;
}
if ($section==='media') {
    if ($writable) {
        echo '<form class="well" method="post" enctype="multipart/form-data" action="'.$esc($url('media')).'">'.$csrf
            .'<label class="well" data-media-drop>Datei hierher ziehen oder auswählen (JPG, PNG, WebP)<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required></label><label>Kategorie<select name="category">';
        foreach ($types as $type) echo '<option>'.$esc($type).'</option>';
        echo '</select></label>'.$checkbox('public','Bild öffentlich freigeben',false).'<button class="btn btn-primary">Bild hochladen</button></form>';
    }
    $filter = (string) ($_GET['category'] ?? '');
    echo '<p><a href="'.$esc($url('media')).'">Alle Medien</a> ';
    foreach ($types as $type) echo ' · <a href="'.$esc($url('media',['category'=>$type])).'">'.$esc($type).'</a>';
    echo '</p><table class="table"><thead><tr><th>Medien</th><th>Adresse zur Wiederverwendung</th><th>Freigabe</th></tr></thead><tbody>';
    foreach ($media as $image) {
        if ($filter!=='' && $filter!==$image['category']) continue;
        $path = $mediaPath($image['id']);
        echo '<tr><td><strong>'.$esc($image['title']).'</strong> · '.$esc($image['category']);
        echo '<br><img src="'.$esc($previewPath($path)).'" width="160" height="90" style="object-fit:contain" alt="">';
        $details = $siteCms->mediaDetails((int) $image['id']);
        $used = $siteCms->mediaUsages((int) $image['id'],false);
        echo '</td><td><input type="text" readonly value="'.$esc($path).'">'
            .($used ? '<br><small>Verwendung: '.$esc(implode(', ',$used)).'</small>' : '').'</td><td>';
        if ($writable) echo '<form method="post" action="'.$esc($url('media')).'">'.$csrf.'<input type="hidden" name="media_id" value="'.(int) $image['id'].'">'
            .$checkbox('public','Unabhängig von Beiträgen öffentlich',$image['public'])
            .$input('alt','Alternativtext',$details['alt_text'] ?? '').$textarea('description','Bildbeschreibung',$details['description'] ?? '')
            .$input('x','Horizontaler Bildfokus (0–100)',$details['position_x'] ?? 50,'number')
            .$input('y','Vertikaler Bildfokus (0–100)',$details['position_y'] ?? 50,'number')
            .'<button class="btn">Details speichern</button>'
            .(!$used ? $checkbox('confirm_delete','Löschen bestätigen',false).'<button class="btn btn-danger" name="operation" value="delete-media">Bild löschen</button>' : '').'</form>';
        echo '</td></tr>';
    }
    echo '</tbody></table><script src="../js/public-website-editor.js?v=5" defer></script>';
    return;
}
if ($section==='roadmap') {
    require __DIR__.'/public-website-roadmap.inc.php';
    return;
}
if ($section==='features') {
    require __DIR__.'/public-website-features.inc.php';
    return;
}
echo '<form method="post" class="well pwa-settings-form" action="'.$esc($url($section)).'">'.$csrf;
$value = $settings[$section];
if ($section==='home') {
    echo '<div class="pwa-fields pwa-home-fields">'
        .$input('value[eyebrow]','Dachzeile',$value['eyebrow']).$imgField('value[image]','Stadionbild',$value['image'])
        .$textarea('value[headline]','Überschrift',$value['headline'],3).$textarea('value[intro]','Einleitung',$value['intro'],5).'</div>';
    $rank = array_flip($value['modules']);
    $keys = array_values(array_unique(array_merge($value['modules'],array_keys($homeModules))));
    echo '<div id="pw-admin-modules" class="pwa-records">';
    foreach ($keys as $index=>$key) {
        if (!isset($homeModules[$key])) continue;
        $option = $value['module_options'][$key] ?? [];
        echo '<fieldset class="pwa-record" data-module draggable="true"><legend>'.$esc($homeModules[$key]).'</legend><div class="pwa-fields">'
            .$checkbox('value[modules]['.$key.']','Sichtbar',isset($rank[$key]))
            .$input('value[order]['.$key.']','Position',$index+1,'number')
            .$input('value[module_options]['.$key.'][title]','Individuelle Überschrift',$option['title'] ?? '')
            .$textarea('value[module_options]['.$key.'][description]','Beschreibung',$option['description'] ?? '')
            .$input('value[module_options]['.$key.'][limit]','Maximale sichtbare Einträge (0 verwendet Standard)',$option['limit'] ?? 0,'number').'</div></fieldset>';
    }
    echo '</div><script src="../js/public-website-editor.js?v=5" defer></script>';
    if ($writable) echo '<button class="btn" name="operation" value="reset-home">Standardlayout wiederherstellen</button> ';
} elseif ($section==='authors') {
    echo '<div class="pwa-fields pwa-home-fields"><p class="pwa-wide">Administratoren und „Konzept FM“ stehen automatisch zur Auswahl. Trage weitere Autorennamen einzeln pro Zeile ein.</p>'
        .$textarea('value[names]','Zusätzliche Autorennamen',implode("\n",$value),7).'</div>';
} elseif ($section==='navigation' || $section==='stats') {
    foreach ($defaults[$section] as $key=>$label) {
        echo $checkbox('value['.$key.'][visible]',$label,isset($value[$key])).$input('value['.$key.'][label]','Bezeichnung',$value[$key] ?? $label);
    }
} elseif ($section==='project') {
    echo $input('value[status]','Projektstatus',$value['status']).$input('value[version]','Projektversion',$value['version'])
        .$input('value[launch]','Geplanter Start',$value['launch']);
    echo '<label>Registrierung<select name="value[registration]">';
    foreach (PublicWebsiteEnrollment::MODES as $mode=>$label) {
        echo '<option value="'.$esc($mode).'" '.($mode===$value['registration']?'selected':'').'>'.$esc($label).'</option>';
    }
    echo '</select></label>';
    $reservations = [];
    foreach ($value['reservations'] ?? [] as $clubId=>$time) {
        $reservations[] = $clubId.': '.(new DateTimeImmutable('@'.(int)$time))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d');
    }
    echo $textarea('value[reservations]','Reservierte Vereine (eine Zeile je Vereins-ID: JJJJ-MM-TT)',implode("\n",$reservations));
    echo $textarea('value[beta_clubs]','Freigegebene Beta-Vereine (Vereins-IDs)',implode(', ',$value['beta_clubs'] ?? []))
        .$textarea('value[excluded_users]','Von öffentlichen Statistiken ausgeschlossene Konten (Benutzer-IDs)',implode(', ',$value['excluded_users'] ?? []));
} elseif ($section==='links') {
    foreach (['discord'=>'Discord-Einladung','forum'=>'Forum','contact'=>'Kontakt','rules'=>'Regelwerk','status'=>'Projekt-/Versionsstatus im Footer'] as $key=>$label) {
        echo $input('value['.$key.']',$label,$value[$key]);
    }
    echo '<p>Die Registrierung folgt den bestehenden Benutzereinstellungen. <a href="?site=all_settings">Systemeinstellungen öffnen</a></p>';
} else {
    echo '<p>Einträge werden in der sichtbaren Reihenfolge gespeichert. Leere Titel werden entfernt.</p>';
    $rows = [...$value, ['', '', '']];
    echo '<div class="pwa-records">';
    foreach ($rows as $i=>$row) {
        $last = $i === count($rows)-1;
        $legend = $last?'Neue Frage':'Frage '.($i+1);
        echo '<fieldset class="pwa-record"><legend>'.$esc($legend).'</legend><div class="pwa-fields">';
        echo $textarea('value['.$i.'][0]','Frage',$row[0],2).$textarea('value['.$i.'][1]','Antwort',$row[1],5)
            .$input('value['.$i.'][2]','Kategorie',$row[2] ?? '').$checkbox('value['.$i.'][3]','Sichtbar',$row[3] ?? true);
        echo '</div></fieldset>';
    }
    echo '</div>';
}
if ($writable) echo '<button class="btn btn-primary">Speichern</button>';
echo '</form>';
if ($section==='project' && $writable && $siteCms->tableExists('public_site_invites')) {
    echo '<form method="post" class="well" action="'.$esc($url('project')).'">'.$csrf.'<h3>Beta-Einladung erstellen</h3>'
        .$input('label','Bezeichnung','').$input('days','Gültig in Tagen',7,'number').$input('uses','Registrierungen pro Code',1,'number')
        .'<button name="operation" value="invite" class="btn btn-primary">Einladungscode erstellen</button></form>';
    echo '<h3>Aktive Einladungen</h3><ul>';
    foreach ($siteCms->rows('SELECT label,expires_at,remaining FROM public_site_invites WHERE remaining>0 AND expires_at>='.time().' ORDER BY expires_at') as $invite) {
        echo '<li>'.$esc($invite['label'] ?: 'Beta-Einladung').' · '.(int) $invite['remaining'].' verfügbar bis '.$esc(date('d.m.Y',$invite['expires_at'])).'</li>';
    }
    echo '</ul>';
    if ($siteCms->tableExists('public_site_subscribers')) {
        echo '<h3>Interessentenliste</h3><ul>';
        foreach (['1'=>'Offizieller Start','2'=>'Neue Entwicklertagebücher','4'=>'Betatests'] as $bit=>$topic) {
            $count = $siteCms->rows('SELECT COUNT(*) AS n FROM public_site_subscribers WHERE confirmed_at>0 AND (topics & '.(int)$bit.')>0')[0]['n'];
            echo '<li>'.$esc($topic).' · '.(int)$count.' bestätigt';
            if ($count>0) echo '<form method="post" style="display:inline" action="?site=public-website&amp;subscriber_export=1">'
                .$csrf.'<input type="hidden" name="topic" value="'.(int)$bit.'">'
                .'<button class="btn btn-small">Bestätigte Adressen exportieren</button></form>';
            echo '</li>';
        }
        echo '</ul>';
    }
}

