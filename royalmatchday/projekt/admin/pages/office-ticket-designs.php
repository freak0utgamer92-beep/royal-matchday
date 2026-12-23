<?php
if(empty($admin['r_admin'])){echo 'Keine Berechtigung.';return;}
require_once __DIR__.'/../../classes/services/OfficeVisualService.class.php';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(empty($_SESSION['office_ticket_csrf']))$_SESSION['office_ticket_csrf']=bin2hex(random_bytes(32));
function ofte($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function oftq($sql,$args=[]){global $db;$s=$db->connection->prepare($sql);if(!$s)throw new RuntimeException('Ticketdaten nicht verfügbar.');try{if($args)$s->bind_param(str_repeat('s',count($args)),...$args);$s->execute();$r=$s->get_result();return $r?$r->fetch_all(MYSQLI_ASSOC):[];}finally{$s->close();}}
$error='';$notice='';$clubs=[];$club=null;$design=[];$match=null;$ready=false;
$clubId=(int)($_POST['club_id']??$_GET['club_id']??0);
try{
    $clubs=oftq("SELECT id,name FROM verein WHERE status=1 ORDER BY name,id");
    if($clubId<1&&$clubs)$clubId=(int)$clubs[0]['id'];
    $ready=OfficeVisualService::ready($db);
    if($_SERVER['REQUEST_METHOD']==='POST'){try{
        if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['office_ticket_csrf'],$_POST['csrf']))throw new InvalidArgumentException('Formular abgelaufen. Bitte erneut öffnen.');
        if(!$ready)throw new InvalidArgumentException('Bitte zuerst Migration '.OfficeVisualService::MIGRATION.' im Bereich Datenbank-Migrationen ausführen.');
        $variant=$_POST['variant']??'standard';if(!is_string($variant))throw new InvalidArgumentException('Ungültige Variante.');
        $action = $_POST['action']??'save';
        if (!oftq('SELECT id FROM verein WHERE id=? AND status=1',[$clubId])) throw new InvalidArgumentException('Verein nicht gefunden.');
        if ($action==='header' || $action==='reset-header') {
            OfficeVisualService::saveHeader($db,$clubId,$_FILES['header_image']??null,$action==='reset-header');
            $notice='Büro-Header aktualisiert.';
        } else {
            $reset=$action==='reset';
            OfficeTicketDesignService::save($db,$clubId,$variant,$_FILES['ticket_image']??null,(int)($admin['id']??0),$reset);
            $x=$reset?50:OfficeVisualService::position($_POST['focus_x']??50);
            $y=$reset?50:OfficeVisualService::position($_POST['focus_y']??50);
            $stmt=$db->connection->prepare('UPDATE office_ticket_design SET focus_x=?,focus_y=? WHERE club_id=?');
            $stmt->bind_param('iii',$x,$y,$clubId);
            $stmt->execute();
            $notice=$reset?'Standardticket wiederhergestellt.':'Ticketdesign gespeichert.';
        }
    }catch(Throwable $exception){$error=$exception instanceof InvalidArgumentException?$exception->getMessage():'Ticket konnte nicht gespeichert werden. Serverprotokoll prüfen.';error_log('Office ticket save: '.get_class($exception));}}
    $club=oftq('SELECT V.id,V.name,V.bild,S.name stadium_name,S.picture stadium_picture FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id=?',[$clubId])[0]??null;
    $design=OfficeVisualService::rows($db,[$clubId])[$clubId]??['variant'=>!empty($club['stadium_picture'])?'stadium':'standard','picture'=>''];
    $matchColumns=array_column(oftq('SHOW COLUMNS FROM spiel'),'Field');$cancelled='';foreach(['cancelled','is_cancelled','abgesagt'] as $column)if(in_array($column,$matchColumns,true))$cancelled.=' AND COALESCE(M.`'.$column.'`,0)=0';
    if(in_array('status',$matchColumns,true))$cancelled.=" AND LOWER(COALESCE(M.status,'')) NOT IN ('cancelled','canceled','abgesagt')";
    $venue=($_GET['venue']??'')==='away'?'away':'home';
    $side=$venue==='away'?'M.gast_verein':'M.home_verein';
    $stadiumId='H.stadion_id';
    foreach(['stadium_id','stadion_id'] as $col)if(in_array($col,$matchColumns,true)){$stadiumId='COALESCE(NULLIF(M.'.$col.',0),H.stadion_id)';break;}
    $match=oftq('SELECT M.id,M.datum,H.name home_name,G.name guest_name,H.bild home_logo,G.bild guest_logo,H.id home_id,M.spieltyp,M.spieltag,M.pokalname,M.saison_id,S.name stadium_name,S.picture stadium_picture FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein LEFT JOIN stadion S ON S.id='.$stadiumId.' WHERE '.$side.'=? AND COALESCE(M.berechnet,0)<>1'.$cancelled.' ORDER BY M.datum,M.id LIMIT 1',[$clubId])[0]??null;
}catch(Throwable $exception){$error=$exception instanceof InvalidArgumentException?$exception->getMessage():'Ticketverwaltung nicht verfügbar. Migration und Serverprotokoll prüfen.';error_log('Office ticket admin: '.get_class($exception));}
$stadiumPicture=(string)($match['stadium_picture']??$club['stadium_picture']??'');
$standard='../img/assets/stadium/asset_stadium_default_large_night.webp';
$stadium=OfficeVisualService::localImage('stadium',$stadiumPicture,'..');
$custom=OfficeTicketDesignService::imagePath('office-tickets',(string)($design['picture']??''),'..');
$previewDesign=isset($match['home_id']) && (int)$match['home_id']!==$clubId ? (OfficeVisualService::rows($db,[(int)$match['home_id']])[(int)$match['home_id']]??[]) : $design;
$background=OfficeVisualService::ticket($previewDesign,$stadiumPicture,'..');
$competitionLogo='';
if($match){
    try {
        if($match['spieltyp']==='Ligaspiel'){
            $league=oftq('SELECT L.name,L.logo FROM saison SE JOIN liga L ON L.id=SE.liga_id WHERE SE.id=?',[(int)$match['saison_id']])[0]??[];
            $competitionLogo=OfficeVisualService::localImage('league',(string)($league['logo']??''),'..');
            $match['competition_label']=$league['name']??'Ligaspiel';
        }else{
            $logo=oftq('SELECT logo FROM competition_logo WHERE match_type=? LIMIT 1',[$match['spieltyp']])[0]['logo']??'';
            $competitionLogo=OfficeVisualService::localImage('cup',(string)$logo,'..');
        }
    } catch (Throwable $ignored) {}
}
$heading=OfficeVisualService::header($design,(string)($club['stadium_picture']??''),(string)($club['bild']??''),'..');
?>
<style>
.oft-admin{max-width:1250px;color:#1c2b45;background:#eaf3fc;padding:20px;border-radius:12px}.oft-admin h1,.oft-admin h2{color:#172b4d}.oft-admin form{background:#fff;padding:16px;border:1px solid #ccd8e8;border-radius:10px;margin:12px 0}.oft-admin label{display:block;margin:10px 0}.oft-admin select,.oft-admin input{max-width:100%;color:#1c2b45;background:white}.oft-admin button{background:#c8102e;color:#fff;border:0;border-radius:6px;padding:9px 14px}.oft-admin .oft-error{padding:10px;background:#fff0ea;color:#9c2038}.oft-admin .oft-success{padding:10px;background:#e1f5e9}.oft-preview{position:relative;min-height:240px;border-radius:12px;background-size:cover;background-position:center;color:white;display:flex;overflow:hidden}.oft-preview-content{background:linear-gradient(90deg,#0b1730cf,#0b17308a);padding:30px;flex:1}.oft-preview h2{color:white}.oft-stub{width:130px;background:#f1f6fc;color:#172b4d;border-left:3px dashed #c8102e;padding:20px;text-align:center}.oft-stub img{max-width:70px;max-height:70px}.oft-hint{font-size:12px;color:#63748d}@media(max-width:600px){.oft-admin{padding:10px}.oft-preview-content{padding:16px}.oft-stub{width:80px;padding:12px}.oft-preview h2{font-size:18px}}
.oft-preview{background-image:none!important}.oft-preview-content{min-width:0;background-size:cover;text-align:center;color:white}.oft-preview-teams{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:12px;margin:12px 0}.oft-preview-teams img{width:65px;height:65px;object-fit:contain}.oft-preview-teams strong{color:white;overflow-wrap:anywhere}.oft-preview-teams [hidden]{display:none}.oft-header-preview{background-position:center;background-size:cover;padding:36px;color:white;font-size:20px;font-weight:bold}
</style>
<section class="oft-admin">
<h1>Managerbüro – Stadiontickets</h1>
<p>Vereinsindividuelle Hintergründe; Spielinformationen werden im Büro dynamisch als HTML angezeigt. Vorhandene Stadionbilder bleiben unverändert.</p>
<?php if($error):?><p class="oft-error" role="alert"><?=ofte($error)?></p><?php endif;?>
<?php if($notice):?><p class="oft-success" role="status"><?=ofte($notice)?></p><?php endif;?>
<?php if(!$ready):?><p class="oft-error">Ticketkonfiguration noch nicht installiert. <a href="?site=database-migrations">Migration <?=OfficeVisualService::MIGRATION?> ausführen</a>. Standardtickets funktionieren bereits ohne Konfiguration.</p><?php endif;?>
<form method="get"><input type="hidden" name="site" value="office-ticket-designs"><label>Verein<select name="club_id"><?php foreach($clubs as $c):?><option value="<?=(int)$c['id']?>" <?=(int)$c['id']===$clubId?'selected':''?>><?=ofte($c['name'])?></option><?php endforeach;?></select></label><label>Vorschau-Begegnung<select name="venue"><option value="home">Heimspiel</option><option value="away" <?=($venue??'')==='away'?'selected':''?>>Auswärtsspiel</option></select></label><button type="submit">Verein und Begegnung anzeigen</button></form>
<?php if($club):?>
<form method="post" enctype="multipart/form-data" data-office-ticket-form>
<input type="hidden" name="csrf" value="<?=ofte($_SESSION['office_ticket_csrf'])?>"><input type="hidden" name="club_id" value="<?=$clubId?>">
<label>Ticketvariante<select name="variant"><option value="standard" <?=$design['variant']==='standard'?'selected':''?>>Standardticket</option><option value="stadium" <?=$design['variant']==='stadium'?'selected':''?>>Vorhandenes Stadionbild verwenden</option><option value="custom" <?=$design['variant']==='custom'?'selected':''?>>Individuelles Ticketbild</option></select></label>
<label>Individuelles Hintergrundbild<input type="file" name="ticket_image" accept="image/jpeg,image/png,image/webp"></label>
<p class="oft-hint">JPG, PNG oder WebP bis 5 MB. Mindestens 800 × 240, höchstens 4800 × 2400 Pixel; Seitenverhältnis 1,5:1 bis 5:1. Kein Text nötig: Namen, Logos und Termine legt das Büro darüber.</p>
<label>Horizontaler Fokus <input name="focus_x" type="range" min="0" max="100" value="<?=OfficeVisualService::position($design['focus_x']??50)?>"> <output></output></label>
<label>Vertikaler Fokus <input name="focus_y" type="range" min="0" max="100" value="<?=OfficeVisualService::position($design['focus_y']??50)?>"> <output></output></label>
<label><input type="checkbox" data-preview-no-logos> Vorschau ohne Vereinslogos</label>
<label><input type="checkbox" data-preview-long-name> Vorschau mit langem Stadionnamen</label>
<div class="oft-preview" data-office-ticket-preview data-standard="<?=ofte($standard)?>" data-background="<?=ofte($background)?>" data-away="<?=($venue??'')==='away'?1:0?>" data-position="<?=OfficeVisualService::position($previewDesign['focus_x']??50)?>% <?=OfficeVisualService::position($previewDesign['focus_y']??50)?>%"  data-stadium="<?=ofte($stadium)?>" data-custom="<?=ofte($custom)?>" style="background-image:url('<?=ofte($background)?>')">
<div class="oft-preview-content" data-ticket-motif>
<span><?php if($competitionLogo):?><img width="28" height="28" src="<?=ofte($competitionLogo)?>" alt=""><?php endif;?> <?=ofte(($match['pokalname']??'')?:($match['competition_label']??$match['spieltyp']??'Designvorschau'))?> <?=!empty($match['spieltag'])?'· '.(int)$match['spieltag'].'. Spieltag':''?></span>
<div class="oft-preview-teams"><?php foreach(['home','guest'] as $side):?>
<?php if($side==='guest'):?><b>VS</b><?php endif;?>
<div><?php $logo=OfficeVisualService::localImage('club',(string)($match[$side.'_logo']??''),'..');if($logo):?><img src="<?=ofte($logo)?>" alt="<?=ofte($match[$side.'_name']??'')?>"><?php endif;?><strong <?=$logo?'hidden':''?>><?=ofte($match[$side.'_name']??($side==='home'?$club['name']:'Kein Gegner angesetzt'))?></strong></div>
<?php endforeach;?></div>
<p data-preview-stadium><?=ofte($match['stadium_name']??$club['stadium_name']??'')?></p>
<?php if($match):?><p><?=date('d.m.Y · H:i',(int)$match['datum'])?> Uhr</p><?php endif;?></div><div class="oft-stub"><?php $crest=OfficeTicketDesignService::imagePath('club',(string)($club['bild']??''),'..');if($crest):?><img src="<?=ofte($crest)?>" alt=""><?php endif;?><p>Büro-Ticket</p><small>Keine Eintrittskarte</small></div></div>
<p><button type="submit" name="action" value="save" <?=$ready?'':'disabled'?>>Ticket speichern</button> <button type="submit" name="action" value="reset" <?=$ready?'':'disabled'?>>Standard wiederherstellen</button></p>
</form>
<form method="post" enctype="multipart/form-data" data-office-header-form>
<input type="hidden" name="csrf" value="<?=ofte($_SESSION['office_ticket_csrf'])?>"><input type="hidden" name="club_id" value="<?=$clubId?>">
<h2>Headerbild des Vereins</h2>
<div class="oft-header-preview" style="background-image:linear-gradient(#0b1730aa,#0b1730cc),url('<?=ofte($heading)?>')"><?=ofte($club['name'])?></div>
<label>Individuelles Headerbild <input type="file" name="header_image" accept="image/jpeg,image/png,image/webp"></label>
<button name="action" value="header" <?=$ready?'':'disabled'?>>Headerbild speichern</button>
<button name="action" value="reset-header" <?=$ready?'':'disabled'?>>Headerbild zurücksetzen</button>
</form>
<?php endif;?>
</section><script defer src="../js/office-ticket-designs.js?v=20261120-1"></script>
