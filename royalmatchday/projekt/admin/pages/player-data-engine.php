<?php
if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
if (!PlayerDataEngineService::ready($db)) {
    echo '<h1>Player Data Engine</h1><p><a href="?site=database-migrations#rmd-migrations">Datenbankmigration 202612090001 einrichten</a></p>';
    return;
}

$base='?site=player-data-engine';
$tabs=['overview'=>'Übersicht','source'=>'FMInside-Import','pool'=>'Player Data Pool','match'=>'Spielerzuordnung',
    'rating'=>'PlayerRating & LQI','clubs'=>'Vereinsquellen','mapping'=>'Attribut-Mapping','facilities'=>'Infrastruktur','runs'=>'Importhistorie'];
$view=is_string($_GET['view']??null) && isset($tabs[$_GET['view']])?$_GET['view']:'overview';
$batch=(int)($_GET['batch']??0);
$readUpload=static function(array $file): string {
    if (($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return '';
    if ($file['error']!==UPLOAD_ERR_OK || $file['size']>6*1024*1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Der Upload ist fehlgeschlagen oder überschreitet 6 MB je Datei.');
    }
    $html=file_get_contents($file['tmp_name']);
    if ($html===false) throw new DomainException('Die hochgeladene Datei konnte nicht gelesen werden.');
    return $html;
};
$status='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $token=$_POST['admincenter_csrf']??null;
    if (!empty($admin['r_demo']) || !is_string($token) || !hash_equals($acCsrf,$token)) {
        http_response_code(403);
        return;
    }
    try {
        $club=(int)($_POST['club_id']??0);
        $squad=$_POST['squad']??'';
        $scalar=static fn(string $key):string=>is_string($_POST[$key]??null)?trim($_POST[$key]):'';
        switch ($scalar('command')) {
            case 'rating-group':
                $selected=is_array($_POST['rating_clubs']??null)?$_POST['rating_clubs']:[];
                $squads=is_array($_POST['rating_squads']??null)?array_filter($_POST['rating_squads'],'is_string'):[];
                if (!$squads) throw new DomainException('Bitte mindestens einen Kaderbereich auswählen.');
                $batch=PlayerDataEngineService::startRatingGroup($db,$scalar('rating_scope'),
                    array_values(array_filter($selected,'is_scalar')),(int)($_POST['rating_league']??0),$scalar('rating_country'),$acId,$squads,
                    $scalar('rating_allow_book_value')==='1',$scalar('rating_reset_initial')==='1',$scalar('rating_run')==='audit');
                $view='runs';
                break;
            case 'rating-preview':
                $selection=$scalar('rating_selection');
                $players=$selection==='selected' && is_array($_POST['rating_players']??null)
                    ?array_values(array_filter($_POST['rating_players'],static fn($value)=>is_string($value)
                        && preg_match('/^(?:(?:player|youthplayer):)?[1-9]\d*$/D',$value))):[];
                if (!in_array($selection,['all','fallback','family','reserve','youth'],true) && !$players) throw new DomainException('Bitte Spieler für die Neubewertung auswählen.');
                $squads=match($selection) {'family','selected'=>['first','reserve','youth'],'reserve','youth'=>[$selection],default=>['first']};
                $batch=PlayerDataEngineService::previewRating($db,$club,$players,$acId,$selection==='fallback',$squads,
                    $scalar('rating_allow_book_value')==='1',$scalar('rating_reset_initial')==='1');
                $view='runs';
                break;
            case 'rating-assignment':
            case 'rating-competition':
                if ($view!=='rating' || !CompetitionStrengthService::ratingReferencesReady($db)) {
                    throw new DomainException('Die Ligareferenzen sind noch nicht eingerichtet.');
                }
                if ($scalar('command')==='rating-assignment') {
                    $matched=CompetitionStrengthService::recordClubEvidence($db,$club,$scalar('competition'),
                        $scalar('evidence_url'),$acId,$scalar('resolve_conflict')==='1');
                    $status=$matched?'Realer Saisonbeleg gespeichert.':'Widerspruch erfasst. Der Verein benötigt eine geprüfte Zuordnung.';
                    break;
                }
                $number=static function(string $value): float {
                    $value=str_replace(',','.',$value);
                    if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',$value)) throw new DomainException('Bitte alle Bewertungsgrenzen und den LQI angeben.');
                    return (float)$value;
                };
                CompetitionStrengthService::registerRealCompetition($db,strtoupper($scalar('competition')),strtoupper($scalar('country')),
                    (int)$scalar('tier'),$scalar('competition_name'),$number($scalar('lqi')),$number($scalar('rating_low')),
                    $number($scalar('rating_high')),$scalar('evidence_url'));
                $status='Realer Wettbewerb für 2026/27 gespeichert.';
                break;
            case 'rating-lqi':
                if ($view!=='rating' || !CompetitionStrengthService::ratingReferencesReady($db)) {
                    throw new DomainException('Die Ligakalibrierung ist noch nicht eingerichtet.');
                }
                $input=str_replace(',','.',$scalar('lqi'));
                if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',$input)) throw new DomainException('Bitte einen gültigen LQI eingeben.');
                CompetitionStrengthService::reviseRealLqi($db,$scalar('competition'),(int)($_POST['version']??0),(float)$input);
                $status='Die neue LQI-Version ist gespeichert.';
                break;
            case 'preview':
                if ($scalar('authorized')!=='1') throw new DomainException('Bitte die Nutzungsfreigabe für diese Dateien bestätigen.');
                $roster=$readUpload($_FILES['roster']??[]);
                $profiles=[];
                $uploads=$_FILES['profiles']??[];
                if (count($uploads['error']??[])>12 || array_sum($uploads['size']??[])>18*1024*1024) {
                    throw new DomainException('Pro Vorschau sind bis zu 12 Profildateien und insgesamt 18 MB Profildaten möglich.');
                }
                foreach ($uploads['error']??[] as $index=>$error) {
                    $html=$readUpload(['error'=>$error,'size'=>$uploads['size'][$index],'tmp_name'=>$uploads['tmp_name'][$index]]);
                    if ($html!=='') $profiles[]=$html;
                }
                $batch=PlayerDataEngineService::savePreview($db,PlayerDataEngineService::preview($roster,$profiles),$acId);
                $view='runs';
                break;
            case 'approve':
                $batch=(int)$_POST['batch'];
                PlayerDataEngineService::approve($db,$batch,$acId,$scalar('rating_approve_large')==='1',$scalar('rating_approve_reset')==='1');
                $status='Vorschau freigegeben.';
                $view='runs';
                break;
            case 'resume':
                $batch=(int)$_POST['batch'];
                $status=PlayerDataEngineService::process($db,$batch).' Datensätze verarbeitet.';
                $view='runs';
                break;
            case 'rollback':
                $batch=(int)$_POST['batch'];
                PlayerDataEngineService::rollback($db,$batch,$acId);
                $status='Die vorherigen Spielwerte wurden wiederhergestellt.';
                $view='runs';
                break;
            case 'bind':
                PlayerDataEngineService::manualBind($db,$scalar('fm_id'),(int)$_POST['tm_id'],$acId);
                $status='Die Quellenzuordnung wurde gespeichert.';
                break;
            case 'initialize':
                $ids=preg_split('/[\s,]+/',$scalar('players'),-1,PREG_SPLIT_NO_EMPTY);
                $batch=PlayerDataEngineService::previewInitialization($db,$ids,$acId);
                $view='runs';
                break;
            case 'club':
                if (!is_string($squad) || !isset(PlayerDataEngineService::SQUADS[$squad])
                    || !RmdSpotlightService::query($db,'SELECT id FROM verein WHERE id=?',[$club])) {
                    throw new DomainException('Bitte einen gültigen Verein und Mannschaftsbereich auswählen.');
                }
                $source=FMInsideSourceParser::source($scalar('source_url'),'clubs');
                RmdSpotlightService::query($db,'INSERT INTO rmd_fm_club(club_id,squad,source_url) VALUES(?,?,?)
                    ON DUPLICATE KEY UPDATE source_url=VALUES(source_url)',[$club,$squad,$source['url']]);
                $status='Die Vereinsquelle wurde gespeichert.';
                break;
            default:
                throw new DomainException('Unbekannte Aktion.');
        }
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning" role="alert">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('Player Data Engine: '.$error->getMessage());
        echo '<p class="alert alert-danger" role="alert">Die Aktion ist fehlgeschlagen. Importläufe können ab dem letzten gespeicherten Stand fortgesetzt werden.</p>';
    }
}
$canWrite=empty($admin['r_demo']);
$form=static function(string $command,int $run=0)use($acCsrf):void {
    echo acActionField($acCsrf).'<input type="hidden" name="command" value="'.acEsc($command).'">';
    if ($run) echo '<input type="hidden" name="batch" value="'.$run.'">';
};
$potential=static function(array $row):string {
    if (($row['potential_min']??null)===null) return '—';
    return $row['potential_min']===$row['potential_max']?(string)$row['potential_min']:$row['potential_min'].'–'.$row['potential_max'];
};
$playerId=(int)($_GET['player']??0);
$scope=($_GET['scope']??'')==='youthplayer'?'youthplayer':'player';
$player=$playerId?ExternalPlayerIdentityService::byInternal($db,$scope,$playerId):null;
$clubId=(int)($_GET['club']??$_POST['club_id']??0);
?>
<section class="ac-settings-card">
    <h1>Player Data Engine</h1>
    <p>Transfermarkt-Kader, FMInside-Ausgangswerte und RMD-Spielerentwicklung</p>
    <p><a href="?site=teamsgenerator#tg-tab-attributes">RMD Attributgenerator öffnen</a></p>
    <nav class="btn-group" aria-label="Player Data Engine">
        <?php foreach ($tabs as $tab=>$label): ?>
            <a class="btn <?=$tab===$view?'btn-primary':'btn-default'?>" href="<?=$base?>&amp;view=<?=acEsc($tab)?>" <?=$tab===$view?'aria-current="page"':''?>><?=acEsc($label)?></a>
        <?php endforeach; ?>
    </nav>
</section>
<?php if ($status!==''): ?><p class="alert alert-success" role="status"><?=acEsc($status)?></p><?php endif; ?>
<section class="ac-settings-card">
<?php if ($view==='overview'):
    $counts=RmdSpotlightService::query($db,'SELECT COUNT(*) AS players,COUNT(tm_id) AS linked FROM rmd_fm_identity')[0];
    $pending=RmdSpotlightService::query($db,"SELECT COUNT(*) AS n FROM rmd_fm_batch WHERE status IN ('queued','running')")[0];
?>
    <h2>Übersicht</h2>
    <div class="row">
        <div class="col-sm-3"><strong><?=(int)$counts['players']?></strong><p>Spielerdatensätze</p></div>
        <div class="col-sm-3"><strong><?=(int)$counts['linked']?></strong><p>Verknüpfte Spieler</p></div>
        <div class="col-sm-3"><strong><?=(int)$counts['players']-(int)$counts['linked']?></strong><p>Vorgemerkte Spieler</p></div>
        <div class="col-sm-3"><strong><?=(int)$pending['n']?></strong><p>Offene Importläufe</p></div>
    </div>
    <p>Für neue Kader zuerst die freigegebenen FMInside-Dateien in den Pool übernehmen und anschließend den Transfermarkt-Import ausführen.</p>
    <p><a href="?site=teamsgenerator">Vereinsimport</a> · <a href="?site=transfermarkt-squad-sync">Transfermarkt-Kader-Abgleich</a> ·
        <a href="?site=youthplayer-tm-create">Jugendspielerimport</a> · <a href="?site=import-governance">Importprotokolle</a></p>
<?php elseif ($view==='rating'): ?>
    <?php require BASE_FOLDER.'/admin/includes/player-rating-calibration.php'; ?>
<?php elseif ($view==='source'): ?>
    <h2>FMInside-Import</h2>
    <p>Freigegebene HTML-Dateien für Profis, Reserve oder U19 und einzelne Spielerprofile hochladen. Der Import ergänzt den Datenpool.</p>
    <?php if ($canWrite): ?>
    <form method="post" enctype="multipart/form-data" action="<?=$base?>&amp;view=source">
        <?php $form('preview'); ?>
        <div class="row">
            <label class="col-md-6">Vereinsquelltext <input class="form-control" type="file" name="roster" accept=".html,.htm,.txt"></label>
            <label class="col-md-6">Spielerquelltexte <input class="form-control" type="file" name="profiles[]" multiple accept=".html,.htm,.txt"></label>
        </div>
        <label><input type="checkbox" name="authorized" value="1" required> Für diese Dateien liegt die Nutzungsfreigabe vor.</label>
        <p><button class="btn btn-primary">Importvorschau erstellen</button></p>
    </form>
    <?php endif; ?>
<?php elseif ($view==='pool' || $view==='match'):
    $filter=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,120):'';
    $page=max(1,min(100000,(int)($_GET['p']??1)));
    $sources=RmdSpotlightService::query($db,'SELECT I.tm_id,S.source_json FROM rmd_fm_identity I JOIN rmd_fm_snapshot S
        ON S.id=(SELECT MAX(X.id) FROM rmd_fm_snapshot X WHERE X.fm_id=I.fm_id)
        WHERE (LENGTH(?)=0 OR S.fm_id=? OR LOCATE(?,JSON_UNQUOTE(JSON_EXTRACT(S.source_json,\'$.name\')))>0
            OR LOCATE(?,JSON_UNQUOTE(JSON_EXTRACT(S.source_json,\'$.full_name\')))>0)
        ORDER BY '.($view==='match'?'(I.tm_id IS NULL) DESC,':'').'S.id DESC LIMIT 51 OFFSET ?',
        [$filter,$filter,$filter,$filter,($page-1)*50]);
?>
    <h2><?=acEsc($tabs[$view])?></h2>
    <?php if ($player):
        $source=PlayerDataEngineService::linkedSource($db,$player['tm']);
        $current=$player['row'];
    ?>
    <h3><?=acEsc($player['name'])?></h3>
    <p><?php if ($player['tm']): ?><a href="https://www.transfermarkt.de/-/profil/spieler/<?=(int)$player['tm']?>" target="_blank" rel="noopener noreferrer">Transfermarkt-Spieler #<?=(int)$player['tm']?></a>
        <?php endif; ?> · RMD <?=acEsc($scope.':'.$playerId)?> · <a href="<?=$base?>&amp;view=match&amp;scope=<?=acEsc($scope)?>&amp;player=<?=$playerId?>">Quellenzuordnung prüfen</a></p>
    <?php if ($source): ?>
    <p><a href="<?=acEsc($source['url'])?>" target="_blank" rel="noopener noreferrer">FMInside-Profil</a>
        · Datenbank <?=acEsc($source['database_version']??$source['edition'])?> · Patch <?=acEsc($source['patch']??'—')?>
        <?php if (!empty($source['snapshot_at'])): ?> · Aktualisiert <?=acEsc(date('d.m.Y H:i',$source['snapshot_at']))?><?php endif; ?></p>
    <p>Rohwerte der Quelle · Stärke <?=acEsc($source['raw_strength']??'—')?> · Potenzial <?=acEsc($source['raw_potential']??'—')?></p>
    <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>Wert</th><th>FMInside</th><th>RMD aktuell</th><th>Herkunft des Ausgangswerts</th></tr></thead>
        <tbody>
        <tr><th>Stärke</th><td><?=acEsc($source['strength']??'—')?></td><td><?=acEsc($current[$scope==='player'?'w_staerke':'strength']??'—')?></td><td>FMInside</td></tr>
        <tr><th>Potenzial</th><td><?=acEsc($potential($source))?></td><td><?=acEsc($current['potenzial']??'—')?></td><td>FMInside</td></tr>
        <?php $mapped=FMInsideImportService::mapPublicAttributes(array_map(static fn($v)=>$v['display'],$source['attributes']??[]),$current['position_main']??'ZM');
        foreach ($mapped as $entry): ?>
            <tr><th><?=acEsc($entry['column'])?></th><td><?=acEsc($entry['value'])?></td>
                <td><?=acEsc($current[$entry['column']]??'—')?></td><td><?=acEsc($entry['type'])?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if (!empty($source['attributes'])): ?><details><summary>Alle Originalattribute anzeigen</summary>
        <div class="table-responsive"><table class="table table-striped">
            <thead><tr><th>Attribut</th><th>Angezeigter Wert</th><th>Rohwert</th></tr></thead>
            <tbody><?php foreach ($source['attributes'] as $name=>$attribute): ?>
                <tr><th><?=acEsc($name)?></th><td><?=acEsc($attribute['display'])?></td><td><?=acEsc($attribute['raw']??'—')?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </details><?php endif; ?>
    <?php else: ?><p>Für diesen Spieler liegt noch keine FMInside-Zuordnung vor.</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($view==='match' && $canWrite):
        $fmId=is_string($_GET['fm']??null) && preg_match('/^[0-9]{1,12}$/D',$_GET['fm'])?$_GET['fm']:'';
        $fmProfile=$fmId!==''?PlayerDataEngineService::latest($db,$fmId):null;
        $matches=[];
        if ($fmProfile && $fmProfile['birthday']) {
            foreach ($fmProfile['aliases'] as $alias) {
                foreach (ExternalPlayerIdentityService::birthCandidates($db,$alias,$fmProfile['birthday']) as $candidate) {
                    $matches[$candidate['scope'].':'.$candidate['id']]=$candidate;
                }
            }
        }
        ?>
        <?php if ($fmProfile): ?>
        <h3><?=acEsc($fmProfile['name'])?> · FM-ID <?=acEsc($fmId)?></h3>
        <?php if (!empty($fmProfile['full_name'])): ?><p><?=acEsc($fmProfile['full_name'])?></p><?php endif; ?>
        <p>Geburtsdatum <?=acEsc($fmProfile['birthday']??'—')?> · Nationalität <?=acEsc($fmProfile['nation']??'—')?></p>
        <?php if ($matches): ?><ul><?php foreach ($matches as $candidate): ?>
            <li><?=acEsc($candidate['name'])?> · <?=acEsc($candidate['scope'].':'.$candidate['id'])?> · Transfermarkt-ID <?=acEsc($candidate['tm']?:'fehlt')?></li>
        <?php endforeach; ?></ul><?php else: ?><p>Keine Kandidaten mit passendem Geburtsdatum und Namen gefunden.</p><?php endif; ?>
        <?php endif; ?>
        <form method="post" action="<?=$base?>&amp;view=match" class="form-inline">
            <?php $form('bind'); ?>
            <label>FM-ID <input class="form-control" name="fm_id" value="<?=acEsc($fmId)?>" required inputmode="numeric" pattern="[0-9]{1,12}"></label>
            <label>Transfermarkt-ID <input class="form-control" name="tm_id" type="number" min="1" required value="<?=$player?(int)$player['tm']:''?>"></label>
            <button class="btn btn-primary">Zuordnung bestätigen</button>
        </form>
        <?php if (getConfig('player_data_engine_allow_preseason_reset',false)): ?>
        <form method="post" action="<?=$base?>&amp;view=match">
            <?php $form('initialize'); ?>
            <label>RMD-Spieler für die Vorsaison neu initialisieren
                <input class="form-control" name="players" value="<?=$player?acEsc($scope.':'.$playerId):''?>" placeholder="player:123, youthplayer:456" required>
            </label>
            <button class="btn btn-default">Spielwerte vergleichen</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
    <form method="get" class="form-inline">
        <input type="hidden" name="site" value="player-data-engine"><input type="hidden" name="view" value="<?=acEsc($view)?>">
        <label>Name oder FM-ID <input class="form-control" name="q" value="<?=acEsc($filter)?>"></label>
        <button class="btn btn-default">Suchen</button>
    </form>
    <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>Spieler</th><th>FM-ID</th><th>Transfermarkt</th><th>Stärke</th><th>Potenzial</th><th>Attribute</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($sources,0,50) as $entry):
            $source=PlayerDataEngineService::decode($entry['source_json']); ?>
            <tr><td><a href="<?=acEsc($source['url'])?>" target="_blank" rel="noopener noreferrer"><?=acEsc($source['name'])?></a></td>
                <td><a href="<?=$base?>&amp;view=match&amp;fm=<?=rawurlencode($source['id'])?>"><?=acEsc($source['id'])?></a></td><td><?=acEsc($entry['tm_id']??'Vorgemerkt')?></td>
                <td><?=acEsc($source['strength']??'—')?></td><td><?=acEsc($potential($source))?></td>
                <td><?=count($source['attributes']??[])?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if (!$sources): ?><p>Keine passenden Quelldatensätze vorhanden.</p><?php endif; ?>
    <?php if ($page>1): ?><a href="<?=$base?>&amp;view=<?=acEsc($view)?>&amp;q=<?=rawurlencode($filter)?>&amp;p=<?=$page-1?>">Zurück</a><?php endif; ?>
    <?php if (count($sources)>50): ?><a href="<?=$base?>&amp;view=<?=acEsc($view)?>&amp;q=<?=rawurlencode($filter)?>&amp;p=<?=$page+1?>">Weiter</a><?php endif; ?>
<?php elseif ($view==='clubs' || $view==='facilities'):
    $clubs=RmdSpotlightService::query($db,'SELECT C.*,V.name FROM rmd_fm_club C JOIN verein V ON V.id=C.club_id
        WHERE (?=0 OR C.club_id=?) ORDER BY V.name,C.squad LIMIT 150',[$clubId,$clubId]);
?>
    <h2><?=acEsc($tabs[$view])?></h2>
    <?php if ($view==='clubs' && $clubId):
        $tmClub=RmdSpotlightService::query($db,'SELECT transfermarkt_verein_id FROM verein WHERE id=?',[$clubId])[0]['transfermarkt_verein_id']??0; ?>
        <p><a href="?site=teamsgenerator&amp;fm_club=<?=$clubId?>#tg-tab-fminside">FMInside-Nachimport für diesen Verein öffnen</a>
        <?php if ($tmClub): ?> · <a href="https://www.transfermarkt.de/-/startseite/verein/<?=(int)$tmClub?>" target="_blank" rel="noopener noreferrer">Transfermarkt-Verein #<?=(int)$tmClub?></a><?php endif; ?></p>
    <?php endif; ?>
    <?php if ($view==='clubs' && $canWrite): ?>
    <form method="post" action="<?=$base?>&amp;view=clubs">
        <?php $form('club'); ?>
        <div class="row">
            <label class="col-md-3">RMD-Vereins-ID <input class="form-control" type="number" min="1" name="club_id" value="<?=$clubId?:''?>" required></label>
            <label class="col-md-3">Mannschaft <select class="form-control" name="squad">
            <?php foreach (PlayerDataEngineService::SQUADS as $key=>$label): ?><option value="<?=acEsc($key)?>"><?=acEsc($label)?></option><?php endforeach; ?>
            </select></label>
            <label class="col-md-6">FMInside-Vereinslink <input class="form-control" type="url" name="source_url" required></label>
        </div>
        <button class="btn btn-primary">Vereinsquelle speichern</button>
    </form>
    <?php endif; ?>
    <?php if ($view==='facilities'): ?>
        <p>Die Jugendtrainerqualität setzt den Startwert neu angelegter Jugendakademien. Trainingsanlagen, Jugendeinrichtungen und Rekrutierung sind als Referenz für den Campus hinterlegt.</p>
    <?php endif; ?>
    <?php foreach ($clubs as $club):
        $trace=$view==='clubs' && $club['squad']!=='sofascore'
            ?PlayerDataEngineService::clubSourceStatus($db,(int)$club['club_id'],$club['squad'],$club['source_url']):null;
        $snapshot=$view==='facilities'?(RmdSpotlightService::query($db,'SELECT values_json FROM rmd_fm_club_snapshot
            WHERE source_url=? ORDER BY id DESC LIMIT 1',[$club['source_url']])[0]??null):null; ?>
        <article class="ac-module-card">
            <h3><?=acEsc($club['name'])?> · <?=acEsc(PlayerDataEngineService::SQUADS[$club['squad']]??'Sofascore')?></h3>
            <a href="<?=acEsc($club['source_url'])?>" target="_blank" rel="noopener noreferrer"><?=$club['squad']==='sofascore'?'Sofascore-Vereinsprofil':'FMInside-Vereinsprofil'?></a>
            <?php if ($trace): ?>
                <p>Externe ID <?=acEsc($trace['id'])?> · <?=acEsc($trace['edition'])?> ·
                    <?=(int)$trace['count']?> Spieler in der letzten Vorschau · <?=acEsc(date('d.m.Y H:i',$trace['imported_at']))?></p>
            <?php elseif ($view==='clubs'): ?><p>Quellenlink hinterlegt</p><?php endif; ?>
            <?php if ($view==='facilities'):
                $values=$snapshot?PlayerDataEngineService::decode($snapshot['values_json']):[];
                $labels=['training'=>'Trainingsanlagen','youth'=>'Jugendeinrichtungen','recruitment'=>'Jugendrekrutierung','coaching'=>'Jugendtrainerqualität'];
                $clubKey=(int)$club['club_id'];
                $active=$values && CampusCenterService::ready($db)?CampusCenterEffects::active($db,$clubKey):[];
                $quality=$values && ImportGovernanceService::tableExists($db,'youth_academy')
                    ?(RmdSpotlightService::query($db,'SELECT training_quality FROM youth_academy WHERE team_id=?',[$clubKey])[0]['training_quality']??null):null;
                $levels=['training'=>$active['training']['infra_level']??null,
                    'youth'=>$active['youth']['infra_level']??$active['academy']['infra_level']??null,
                    'recruitment'=>$active['scouting']['infra_level']??null,'coaching'=>$quality];
            ?>
            <?php if ($values): ?><dl><?php foreach ($values as $key=>$item): ?>
                <dt><?=acEsc($labels[$key])?></dt><dd>FMInside <?=acEsc($item['value'])?> / 100 · <?=acEsc($item['label'])?>
                    <?php if (isset($levels[$key])): ?> · RMD <?=$key==='coaching'?'Qualität':'Ausbaustufe'?> <?=(int)$levels[$key]?><?php endif; ?></dd>
            <?php endforeach; ?></dl><?php else: ?><p>Für diese Quelle liegen noch keine Infrastrukturwerte vor.</p><?php endif; ?>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if (!$clubs): ?><p>Keine Vereinsquellen hinterlegt.</p><?php endif; ?>
<?php elseif ($view==='mapping'):
    $position=PlayerRatingService::position(is_string($_GET['position']??null)?$_GET['position']:'MS');
?>
    <h2>Attribut-Mapping</h2>
    <form method="get" class="form-inline">
        <input type="hidden" name="site" value="player-data-engine"><input type="hidden" name="view" value="mapping">
        <label>Hauptposition <select class="form-control" name="position">
        <?php foreach (['T','LV','IV','RV','DM','ZM','OM','LM','RM','LS','MS','RS'] as $choice): ?>
            <option <?=$choice===$position?'selected':''?>><?=acEsc($choice)?></option>
        <?php endforeach; ?>
        </select></label>
        <button class="btn btn-default">Mapping anzeigen</button>
    </form>
    <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>RMD-Attribut</th><th>Herkunft</th><th>FMInside-Werte</th></tr></thead>
        <tbody><?php foreach (FMInsideImportService::publicMapping($position) as $column=>$entry): ?>
            <tr><th><?=acEsc($column)?></th><td><?=acEsc($entry['type'])?></td>
                <td><?=acEsc(implode(' · ',array_map(static fn($term)=>$term[0].' ('.round($term[1]*100).' %)', $entry['terms'])))?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
<?php elseif ($view==='runs'):
    $runs=RmdSpotlightService::query($db,"SELECT id,status,created_at,admin_id,approved_by FROM rmd_fm_batch WHERE LEFT(status,3)<>'ag_' ORDER BY id DESC LIMIT 40");
    $run=$batch?RmdSpotlightService::query($db,"SELECT * FROM rmd_fm_batch WHERE id=? AND LEFT(status,3)<>'ag_'",[$batch])[0]??null:null;
    $labels=['preview'=>'Vorschau','queued'=>'Freigegeben','running'=>'Wird verarbeitet','completed'=>'Abgeschlossen','linked'=>'Zuordnung','reverted'=>'Zurückgesetzt'];
?>
    <h2>Importhistorie</h2>
    <?php if ($run):
        $plan=PlayerDataEngineService::decode($run['changes_json']); ?>
        <h3>Lauf #<?=$batch?> · <?=acEsc($labels[$run['status']])?></h3>
        <?php if (isset($plan['rating_group'])):
            $groupTotal=count($plan['rating_group']);
            $groupCount=array_sum(array_column($plan['children'],'count'));
            $childIds=array_values(array_filter(array_column($plan['children'],'batch')));
            $childStates=$childIds?array_column(RmdSpotlightService::query($db,
                'SELECT id,status FROM rmd_fm_batch WHERE id IN ('.implode(',',array_fill(0,count($childIds),'?')).')',
                $childIds),'status','id'):[]; ?>
            <h4>Kader mehrerer Vereine</h4>
            <p><?=(int)$plan['cursor']?> von <?=$groupTotal?> Vereinen geprüft · <?=$groupCount?> Spieler mit Vorschauwerten</p>
            <?php require __DIR__.'/../includes/player-rating-stock-audit.php'; ?>
            <?php foreach ($plan['children'] as $entry):
                $childState=$childStates[$entry['batch']]??null; ?>
            <p><?=acEsc($entry['name'])?> ·
                <?php if ($entry['batch']): ?><a href="<?=$base?>&amp;view=runs&amp;batch=<?=(int)$entry['batch']?>">Vorschau öffnen</a>
                · <?=(int)$entry['count']?> Spieler · <?=(int)$entry['skipped']?> mit Handlungsbedarf
                <?php if ($childState): ?> · <?=acEsc($labels[$childState]??$childState)?><?php endif; ?>
                <?php else: ?><?=acEsc($entry['reason'])?><?php endif; ?>
            </p>
            <?php if (isset($entry['rating'])):
                $squadComparison=$entry['rating']; ?>
            <p>Reale Liga <?=acEsc($squadComparison['real_league']??$squadComparison['reference_status']['reason']??'Nicht belegt')?> ·
                <?=(int)$squadComparison['rated_first']?> von <?=(int)$squadComparison['before']['players']?> Profis mit Vorschlag
                <?php if (!empty($squadComparison['reference_status']['reason'])): ?>
                    · <a href="<?=$base?>&amp;view=rating&amp;club=<?=(int)$squadComparison['club']?>">Ligabeleg prüfen</a>
                <?php endif; ?></p>
            <?php require __DIR__.'/../includes/player-rating-squad-comparison.php'; endif; ?>
            <?php endforeach; ?>
        <?php elseif (isset($plan['rating'])):
            $ratingRun=$plan['rating'];
            $ratingTotal=count($plan['initialization']);
            $ratingDone=(int)($plan['cursor']??0); ?>
            <?php if (!empty($plan['retry_reason'])): ?><p class="alert alert-warning">Neubewertung pausiert · <?=acEsc($plan['retry_reason'])?></p><?php endif; ?>
            <h4><?=acEsc($ratingRun['name'])?> · Kader-Neubewertung</h4>
            <?php if (!empty($plan['audit_only'])): ?><p>Bestandsprüfung zur Ansicht</p><?php endif; ?>
            <?php if (!empty($ratingRun['reset_initial'])): ?><p>Einmalige administrative Neufestlegung</p><?php endif; ?>
            <?php if (!empty($ratingRun['reference_status']['reason'])): ?><p><?=acEsc($ratingRun['reference_status']['reason'])?></p><?php endif; ?>
            <p><?=$ratingDone?> von <?=$ratingTotal?> freigegebenen Spielern verarbeitet · <?=count($ratingRun['skipped'])?> mit Handlungsbedarf</p>
            <?php $squadComparison=$ratingRun; require __DIR__.'/../includes/player-rating-squad-comparison.php'; ?>
            <p>Startelf <?=acEsc(PlayerRatingService::format($ratingRun['before']['lineup']))?> → <?=acEsc(PlayerRatingService::format($ratingRun['after']['lineup']))?>
                · Bank <?=acEsc(PlayerRatingService::format($ratingRun['before']['bench']))?> → <?=acEsc(PlayerRatingService::format($ratingRun['after']['bench']))?></p>
            <?php foreach ($ratingRun['skipped'] as $entry): ?>
            <p><?=acEsc($entry['name'])?> · <?=acEsc($entry['reason'])?></p>
            <?php endforeach; ?>
            <?php foreach ($plan['initialization'] as $item): ?>
            <details>
                <summary><?=acEsc($item['name'])?> · <?=acEsc(['first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'][$item['rating']['squad']??'first'])?> · <?=acEsc(PlayerRatingService::format((float)$item['rating']['previous']))?> → <?=acEsc(PlayerRatingService::format($item['rating']['basis']))?></summary>
                <p>FMInside <?=acEsc(PlayerRatingService::format($item['rating']['fm']))?> · Ziel <?=acEsc(number_format($item['rating']['target'],4,',',''))?>
                    · Abweichung <?=acEsc(number_format($item['rating']['deviation'],4,',',''))?> · Positionsgerechte Attributkalibrierung
                    <?php if ($item['rating']['approximate']??false): ?> · Nächstgelegene plausible Bewertung<?php endif; ?></p>
                <?php $ratingDetails=$item['rating']; require __DIR__.'/../includes/player-rating-evidence.php'; ?>
                <?php if (!empty($item['rating']['development_before_reset'])): ?>
                <p>Entwicklungsstand vor der Neufestlegung · <?=acEsc($item['rating']['development_before_reset'])?></p>
                <?php endif; ?>
                <?php if (!empty($item['rating']['positions_after'])): ?>
                <p>Positionsstärken
                <?php foreach ($item['rating']['positions_after'] as $position=>$value): ?>
                    · <?=acEsc($position)?> <?=acEsc(PlayerRatingService::format($item['rating']['positions_before'][$position]??null))?> → <?=acEsc(PlayerRatingService::format($value))?>
                <?php endforeach; ?>
                </p>
                <?php endif; ?>
                <p>Geschützte Attribute: <?=acEsc(implode(', ',$item['rating']['locks'])?:'Keine manuellen Sperren')?></p>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>Attribut</th><th>Bisher</th><th>Neu</th><th>Differenz</th></tr></thead>
                    <tbody><?php foreach ($item['after'] as $key=>$value):
                        if (!preg_match('/^(ga_|pa_|standard_)/',$key)) continue;
                        $old=$item['before'][$key]??null;
                        $delta=$old!==null?(int)$value-(int)$old:null; ?>
                        <tr><th><?=acEsc(str_starts_with($key,'ga_')?PlayerGlobalAttributeService::getAttributeLabelDe(substr($key,3)):$key)?></th>
                            <td><?=acEsc($old??'–')?></td><td><?=acEsc($value)?></td>
                            <td class="<?=$delta>0?'text-success':($delta<0?'text-danger':'')?>"><?=acEsc($delta===null?'–':($delta>0?'+'.$delta:$delta))?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            </details>
            <?php endforeach; ?>
        <?php elseif (isset($plan['initialization'])): ?>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Spieler</th><th>Feld</th><th>Vorher</th><th>Nachher</th></tr></thead><tbody>
            <?php foreach ($plan['initialization'] as $item): foreach ($item['after'] as $key=>$value):
                if (in_array($key,['development_phase1','fminside_attributes_json'],true) || (string)$item['before'][$key]===(string)$value) continue; ?>
                <tr><td><?=acEsc($item['name'])?></td><th><?=acEsc($key)?></th><td><?=acEsc($item['before'][$key]??'—')?></td><td><?=acEsc($value??'—')?></td></tr>
            <?php endforeach; endforeach; ?></tbody></table></div>
        <?php elseif (isset($plan['players'])): ?>
        <p><?=count($plan['players'])?> Quelldatensätze · <?=(int)($plan['cursor']??0)?> verarbeitet</p>
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Spieler</th><th>Mannschaft laut Quelle</th><th>Stärke</th><th>Potenzial</th><th>Attribute</th></tr></thead><tbody>
        <?php foreach ($plan['players'] as $player): ?>
            <tr><th><?=acEsc($player['name'])?></th><td><?=acEsc($player['source_team']??'—')?></td><td><?=acEsc($player['strength']??'—')?></td>
                <td><?=acEsc($potential($player))?></td><td><?=count($player['attributes']??[])?></td></tr>
        <?php endforeach; ?></tbody></table></div>
        <?php elseif (isset($plan['sources'])): ?>
        <p><?=(int)($plan['saved']??0)?> Quelldatensätze gespeichert.</p>
        <?php foreach ($plan['sources'] as $squad=>$source): ?><p><?=acEsc(PlayerDataEngineService::SQUADS[$squad]??$squad)?>
            · <a href="<?=acEsc($source['url'])?>" target="_blank" rel="noopener noreferrer"><?=acEsc($source['edition'])?></a>
        </p><?php endforeach; ?>
        <?php elseif (isset($plan['fm_id'])): ?><p>FM-ID <?=acEsc($plan['fm_id'])?> · Transfermarkt-ID <?=(int)$plan['tm_id']?></p><?php endif; ?>
        <?php if ($canWrite && $run['status']==='preview' && empty($plan['audit_only']) && (!isset($plan['rating']) || $ratingTotal>0)
            && (!isset($plan['rating_group']) || $groupCount>0)): ?>
            <form method="post" action="<?=$base?>&amp;view=runs"><?php $form('approve',$batch); ?>
                <?php if (!empty($plan['reset_initial']) || !empty($plan['rating']['reset_initial'])): ?>
                <p><label><input type="checkbox" name="rating_approve_reset" value="1" required> Einmalige Neufestlegung der gezeigten Ausgangsbewertungen freigeben</label></p>
                <?php endif; ?>
                <?php if (!empty($plan['rating']['requires_review']) || array_filter($plan['children']??[],static fn($entry)=>!empty($entry['requires_review']))
                    || PlayerDataEngineService::requiresRatingReview($plan['initialization']??[])): ?>
                <p><label><input type="checkbox" name="rating_approve_large" value="1" required> Abweichungen über sechs Punkte geprüft und freigegeben</label></p>
                <?php endif; ?>
                <button class="btn btn-primary"><?=(isset($plan['rating']) || isset($plan['rating_group']))?'Neubewertung übernehmen':'Vorschau freigeben'?></button>
            </form>
        <?php elseif ($canWrite && in_array($run['status'],['queued','running'],true)): ?>
            <form method="post" action="<?=$base?>&amp;view=runs"><?php $form('resume',$batch); ?><button class="btn btn-primary">Nächsten Abschnitt verarbeiten</button></form>
            <?php if (isset($plan['rating'])): ?>
            <form method="post" action="<?=$base?>&amp;view=runs"><?php $form('rollback',$batch); ?>
                <button class="btn btn-default"><?=$ratingDone>0?'Lauf abbrechen und Änderungen zurücksetzen':'Neubewertung abbrechen'?></button></form>
            <?php endif; ?>
        <?php elseif ($canWrite && $run['status']==='completed' && isset($plan['initialization'])): ?>
            <form method="post" action="<?=$base?>&amp;view=runs"><?php $form('rollback',$batch); ?><button class="btn btn-default">Spielwerte wiederherstellen</button></form>
        <?php endif; ?>
    <?php endif; ?>
    <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Lauf</th><th>Status</th><th>Erstellt</th><th>Admin-ID</th><th>Freigegeben von</th></tr></thead><tbody>
        <?php foreach ($runs as $entry): ?>
            <tr><th><a href="<?=$base?>&amp;view=runs&amp;batch=<?=(int)$entry['id']?>">#<?=(int)$entry['id']?></a></th>
                <td><?=acEsc($labels[$entry['status']])?></td><td><?=acEsc(date('d.m.Y H:i',(int)$entry['created_at']))?></td>
                <td><?=(int)$entry['admin_id']?></td><td><?=acEsc($entry['approved_by']??'—')?></td></tr>
        <?php endforeach; ?>
    </tbody></table></div>
<?php endif; ?>
</section>

