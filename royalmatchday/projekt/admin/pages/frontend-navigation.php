<?php
if (empty($admin['r_admin']) && empty($admin['r_demo'])) {
    echo '<p>'.escapeOutput(getMessage('error_access_denied')).'</p>';
    return;
}

require_once BASE_FOLDER.'/classes/services/NavigationCenterService.class.php';
if (session_status()!==PHP_SESSION_ACTIVE) session_start();
$_SESSION['navigation_center_csrf']??=bin2hex(random_bytes(32));
$token=$_SESSION['navigation_center_csrf'];
$readonly=empty($admin['r_admin'])||!empty($admin['r_demo']);
$escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$notice='';$error='';$selection='';
try {
    // Admin config and frontend config are distinct. Always obtain the actual frontend catalogue.
    $frontendConfig=ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_FRONTEND,['page','block','action']);
    $frontendPages=$frontendConfig['page'];
    $catalogue=NavigationCenterService::catalogue($frontendPages,$i18n,NavigationCenterService::rows($db));
    $state=NavigationCenterService::editorState($db);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        try {
            if ($readonly||!is_string($_POST['csrf']??null)||!hash_equals($token,$_POST['csrf'])) throw new InvalidArgumentException('Die Aktion ist für diese Sitzung nicht freigegeben.');
            $operation=$_POST['nav_operation']??'';
            $revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT);
            if (!is_string($operation)||$revision===false) throw new InvalidArgumentException('Ungültige Anfrage.');
            $raw=$_POST['nav_payload']??'';
            if(!is_string($raw)||strlen($raw)>1600000)throw new InvalidArgumentException('Der Entwurf ist zu groß.');
            $selection=is_string($_POST['nav_selection']??null)?$_POST['nav_selection']:'';
            $payload=in_array($operation,['draft','save_and_publish'],true)?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
            if (!is_array($payload)) throw new InvalidArgumentException('Ungültiger Entwurf.');
            NavigationCenterService::edit($db,$operation,$revision,$payload,$catalogue);
            $notice=['draft'=>'Entwurf gespeichert.','publish'=>'Navigation veröffentlicht.','save_and_publish'=>'Navigation veröffentlicht.','restore'=>'Vorherige Version wiederhergestellt.'][$operation];
            $state=NavigationCenterService::editorState($db);
            if($operation!=='draft')$catalogue=NavigationCenterService::catalogue($frontendPages,$i18n,NavigationCenterService::rows($db));
        } catch (InvalidArgumentException | JsonException $exception) {
            $error=$exception instanceof JsonException?'Der Entwurf konnte nicht gelesen werden.':$exception->getMessage();
        } catch (Throwable $exception) {
            error_log('NavigationCenter write: '.$exception->getMessage());
            $error='Die Änderung konnte nicht gespeichert werden.';
        }
    }
} catch (Throwable $exception) {
    error_log('NavigationCenter editor: '.$exception->getMessage());
    echo '<h1>NavigationCenter 2.0</h1><p>Der Editor benötigt die Datenbankmigration '.NavigationCenterService::MIGRATION.'.</p>';
    return;
}
$editorItems=$catalogue;
foreach($state['draft']['items']??[] as $id=>$item) {
    $editorItems[$id]=array_replace($editorItems[$id]??['available'=>true,'allowed'=>[],'condition'=>''],$item);
}
$settings=$state['draft']['settings']??$state['settings'];
$context=rtrim((string)getConfig('context_root'),'/');
$preview=($_GET['nav_preview']??'')==='1';
?>
<link rel="stylesheet" href="<?=$escape($context)?>/css/navigation-center.css?v=20261120-2">
<section class="nc-admin">
<h1>NavigationCenter 2.0</h1>
<?php if($error!==''):?><p class="nc-admin-error" role="alert"><?=$escape($error)?></p><?php endif;?>
<?php if($notice!==''):?><p class="nc-admin-notice" role="status"><?=$escape($notice)?></p><?php endif;?>
<?php if($preview):
    $audience=in_array($_GET['nav_role']??null,['guest','user','admin'],true)?$_GET['nav_role']:'user';
    $menu=NavigationCenterService::project($editorItems,$frontendPages,WebSoccer::getInstance(),'',$audience==='guest'?'guest':'user',$audience,$settings);
    $printTree=static function(array $nodes)use(&$printTree,$escape): void {
        echo '<ul>';
        foreach($nodes as $node) {
            echo '<li>'.$escape($node['icon']&&!str_starts_with($node['icon'],'icon-')?$node['icon'].' ':'').$escape($node['label']);
            if($node['url']!=='#')echo '<small> '.$escape($node['url']).'</small>';
            if($node['children'])$printTree($node['children']);
            echo '</li>';
        }
        echo '</ul>';
    };
?>
<p><?=$state['draft']!==null?'Vorschau des gespeicherten Entwurfs':'Vorschau der veröffentlichten Navigation'?></p>
<p><a href="?site=frontend-navigation">Zurück zum Editor</a></p>
<p><?php foreach(['guest'=>'Gäste','user'=>'Manager','admin'=>'Administratoren'] as $role=>$label):?><a class="btn<?=$role===$audience?' btn-primary':''?>" href="?site=frontend-navigation&amp;nav_preview=1&amp;nav_role=<?=$role?>"><?=$label?></a> <?php endforeach;?></p>
<div class="nc-admin-grid">
<?php foreach(['desktop'=>'Desktop','tablet'=>'Tablet','mobile'=>'Smartphone'] as $screen=>$label):?>
<section><h2><?=$label?></h2><?php foreach(['left'=>'Links','top'=>'Oben'] as $side=>$title):?>
<h3><?=$title?></h3>
<?php if(!$settings[$side.'_'.$screen]):?><p>Ausgeblendet</p><?php else:$printTree($menu[$screen==='mobile'?'mobile'.ucfirst($side):$side]);endif;?>
<?php endforeach;?></section>
<?php endforeach;?>
</div>
<?php else:?>
<div data-nc-admin data-readonly="<?=$readonly?'1':'0'?>">
<script type="application/json" data-nc-catalogue><?=json_encode(['live'=>array_map([NavigationCenterService::class,'itemValues'],$catalogue),'items'=>$editorItems,'settings'=>$settings,'selection'=>$selection],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)?></script>
<div class="nc-admin-grid">
<section class="nc-admin-sidebar">
    <input type="search" data-nc-search aria-label="Menüpunkte suchen" placeholder="Menüpunkt suchen …">
    <label class="nc-admin-sort">Sortierung <select data-nc-order><option value="leftOrder">Links</option><option value="topOrder">Oben</option></select></label>
    <ul data-nc-items></ul>
    <?php if(!$readonly):?><button type="button" class="btn" data-nc-add>Hauptpunkt anlegen</button><?php endif;?>
</section>
<section class="nc-admin-detail">
    <div data-nc-fields></div>
</section>
</div>
<details class="nc-admin-device">
    <summary>Anzeige nach Bildschirmgröße</summary>
    <div class="nc-admin-placement" data-nc-settings></div>
</details>
<form method="post" action="?site=frontend-navigation" data-nc-form class="nc-admin-actions">
    <input type="hidden" name="csrf" value="<?=$escape($token)?>">
    <input type="hidden" name="revision" value="<?=(int)$state['revision']?>">
    <input type="hidden" name="nav_payload">
    <input type="hidden" name="nav_selection">
    <span data-nc-status role="status"><?=$state['draft']!==null?'Gespeicherter Entwurf liegt vor.':'Veröffentlichte Version'?></span>
    <a class="btn" href="?site=frontend-navigation&amp;nav_preview=1" target="_blank" rel="noopener">Vorschau öffnen</a>
    <?php if(!$readonly):?>
    <button class="btn" name="nav_operation" value="draft">Entwurf speichern</button>
    <button class="btn btn-primary" name="nav_operation" value="save_and_publish" <?=$state['draft']===null?'disabled':''?>>Navigation veröffentlichen</button>
    <button class="btn" name="nav_operation" value="restore" <?=empty($state['has_previous'])?'disabled':''?>>Vorherige Version wiederherstellen</button>
    <?php endif;?>
</form>
</div>
<script defer src="<?=$escape($context)?>/js/navigation-center.js?v=20261120-2"></script>
<?php endif;?>
</section>
