<?php
$e=static fn($value):string=>escapeOutput((string)$value);
$rating=static fn($value):string=>PlayerRatingService::format(is_numeric($value)?(float)$value:null);
$dash='—';
$columns=['take'=>'Auswahl','player'=>'Spieler','position'=>'Pos.','age'=>'Alter','nation'=>'Nation','market'=>'Marktwert',
    'fm'=>'FM Stärke','fmp'=>'FM POT','rmd'=>'RMD Stärke','rmdp'=>'RMD POT','status'=>'Status','details'=>'Details'];
$types=['first'=>'Profimannschaft','youth'=>'Jugendmannschaft','reserve'=>'Reserve'];
$labels=['ready'=>'Importbereit','existing'=>'Im Bestand','birthday'=>'Geburtsdatum fehlt','age'=>'Nicht altersberechtigt','identity'=>'Identitätskonflikt'];
$firstId=array_key_first($preview['rosters']);
$first=$family['teams'][$firstId];
$crest=$metadata['logo']['value']??$first['context']['header']['logo_url']??'';
$clubName=($metadata['name']['value']??'')?:$first['name'];
$unresolved=array_filter($fmMatches,static fn(array $match):bool=>!in_array($match['status'],['matched','review'],true));
$sourceProblems=[];
foreach ($unresolved as $match) {
    $message=$match['status']==='ambiguous'?'FMInside-Zuordnung mehrdeutig':'FMInside-Identitätskonflikt';
    foreach ($match['blocked_tm']??[] as $tm) $sourceProblems[$tm]=$message;
}
$rowProblem=static fn(array $row):string=>!$row['selectable']?($labels[$row['import_status']]??'Importprüfung erforderlich')
    :($row['association']?'':($sourceProblems[$row['tm']]??''));
$assetVersion=static fn(string $path):int=>(int)filemtime(__DIR__.'/../'.$path);
$bulk=static function(string $group,bool $withIdentity):void { ?>
    <div class="tg-pv-actions" aria-label="Sammelaktionen">
        <button type="button" class="btn btn-outline-secondary" data-tg-bulk="select" data-tg-group="<?=$group?>">Alle auswählen</button>
        <button type="button" class="btn btn-outline-secondary" data-tg-bulk="clear" data-tg-group="<?=$group?>">Alle abwählen</button>
        <?php if ($withIdentity): ?>
            <button type="button" class="btn btn-outline-secondary" data-tg-bulk="confirm" data-tg-group="<?=$group?>">Bestätigbare Identitäten bestätigen</button>
            <button type="button" class="btn btn-outline-secondary" data-tg-bulk="unconfirm" data-tg-group="<?=$group?>">Bestätigungen entfernen</button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" data-tg-bulk="reset" data-tg-group="<?=$group?>">Auswahl zurücksetzen</button>
    </div>
<?php };
?>
<link rel="stylesheet" href="css/teamsgenerator-club-preview.css?v=<?=$assetVersion('css/teamsgenerator-club-preview.css')?>">
<form method="post" action="index.php?site=teamsgenerator" class="tg-pv" data-tg-club-selection data-ac-confirmation-form>
    <input type="hidden" name="show" value="tmimport">
    <input type="hidden" name="admincenter_csrf" value="<?=$e($csrf)?>">
    <input type="hidden" name="tm_draft" value="<?=$e($token)?>">
    <header class="tg-pv-header">
        <?php if ($crest): ?><img src="<?=$e($crest)?>" alt="" width="56" height="56"><?php endif; ?>
        <div><h2><?=$e($clubName)?></h2><p><?= $family['existing']?'Vereinsnachimport':'Vereinsimport' ?> · Importvorschau</p></div>
    </header>
    <?php if ($warnings): ?>
        <ul class="alert alert-warning"><?php foreach ($warnings as $warning): ?><li><?=$e($warning)?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <div class="tg-pv-metrics" aria-label="Kennzahlen der Profimannschaft">
        <?php foreach (['recognized'=>'Erkannte Profis','ready'=>'Importbereit','fm'=>'Mit FMInside','fallback'=>'RMD-Fallback','skipped'=>'Übersprungen'] as $key=>$label): ?>
            <div><strong data-tg-metric="<?=$key?>">—</strong><span><?=$e($label)?></span></div>
        <?php endforeach; ?>
    </div>
    <nav class="tg-pv-tabs" role="tablist" aria-label="Importvorschau">
        <button type="button" role="tab" id="tg-tab-overview" aria-controls="tg-panel-overview" aria-selected="true">Übersicht</button>
        <?php foreach ($preview['rosters'] as $teamId=>$rows):
            $type=$family['teams'][$teamId]['type'];
            $ready=count(array_filter($rows,static fn(array $row):bool=>$row['import_status']==='ready')); ?>
            <?php $issueCount=count(array_filter($rows,$rowProblem)); ?>
            <button type="button" role="tab" id="tg-tab-<?=(int)$teamId?>" aria-controls="tg-panel-<?=(int)$teamId?>" aria-selected="false" tabindex="-1">
                <?=$e($types[$type])?> <span><?=$ready?> / <?=count($rows)?></span>
                <span class="tg-pv-tab-warning" data-tg-tab-warning <?=$issueCount?'':'hidden'?>
                    title="<?=$issueCount?> Spieler mit Prüfhinweis"><span aria-hidden="true">!</span>
                    <span class="tg-pv-sr" data-tg-tab-warning-text><?=$issueCount?> Spieler mit Prüfhinweis</span>
                </span>
            </button>
        <?php endforeach; ?>
        <button type="button" role="tab" id="tg-tab-diagnosis" aria-controls="tg-panel-diagnosis" aria-selected="false" tabindex="-1">Importdiagnose</button>
    </nav>
    <section class="tg-pv-card" id="tg-panel-overview" role="tabpanel" aria-labelledby="tg-tab-overview">
        <h3>Vereinsstammdaten</h3>
        <div class="tg-pv-meta">
            <?php foreach ($metadata as $key=>$field): ?>
                <div>
                    <?php if ($field['editable']): ?>
                        <label for="tg-meta-<?=$e($key)?>"><?=$e(ClubImportMetadataService::LABELS[$key])?></label>
                        <input id="tg-meta-<?=$e($key)?>" class="form-control" name="club_metadata[<?=$e($key)?>]" value="<?=$e($field['value']?:'')?>">
                    <?php else: ?>
                        <strong><?=$e(ClubImportMetadataService::LABELS[$key])?></strong><div><?=$e($field['value']?:$dash)?></div>
                    <?php endif; ?>
                    <small><?=$e($field['source']?:$dash)?> · <?=$e($field['status'])?>
                        <?php if ($field['current']): ?> · Bestand <?=$e($field['current'])?><?php endif; ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($sofaUrl): ?><p>Sofascore · <?=count($sofa)?> ergänzende Datensätze</p><?php endif; ?>
        <h3>Gesamtauswahl</h3>
        <?php $bulk('all',(bool)$fmSettings); ?>
    </section>
    <?php foreach ($preview['rosters'] as $teamId=>$rows):
        $team=$family['teams'][$teamId];
        $squad=$team['type'];
        $ready=count(array_filter($rows,static fn(array $row):bool=>$row['import_status']==='ready'));
        require __DIR__.'/teamsgenerator-club-roster.php';
    endforeach; ?>
    <section class="tg-pv-card" id="tg-panel-diagnosis" role="tabpanel" aria-labelledby="tg-tab-diagnosis" hidden>
        <h3>Importdiagnose</h3>
        <details><summary>Erkannte Quellen</summary>
            <ul><?php foreach ($preview['rosters'] as $teamId=>$rows): $team=$family['teams'][$teamId]; ?>
                <li><a href="<?=$e($team['url'])?>" target="_blank" rel="noopener noreferrer"><?=$e($team['name'])?></a>
                    · Transfermarkt-ID <?=(int)$teamId?> · <?=count($rows)?> im Kader
                    <?=$team['type']==='youth'?' · Ausgewählte Jugendquelle':''?></li>
            <?php endforeach; ?>
            <?php foreach ($fmInput['sources'] as $source): ?>
                <li><a href="<?=$e($source['url'])?>" target="_blank" rel="noopener noreferrer">FMInside <?=$e($source['edition'])?></a>
                    · <?=(int)$source['count']?> Quellenprofile</li>
            <?php endforeach; ?></ul>
        </details>
        <?php if (!empty($saved['diagnostics'])): ?>
        <details><summary>Weitere Nachwuchsquellen und Suchhinweise</summary>
            <ul><?php foreach ($saved['diagnostics'] as $note): ?><li><?=$e($note)?></li><?php endforeach; ?></ul>
        </details>
        <?php endif; ?>
        <?php $sourceErrors=array_unique(array_merge($fmInput['warnings']??[],$fmInput['profile_queue']['failed']??[])); ?>
        <?php if ($sourceErrors): ?><details><summary>Quellen- und HTTP-Fehler</summary>
            <ul><?php foreach ($sourceErrors as $note): ?><li><?=$e($note)?></li><?php endforeach; ?></ul>
        </details><?php endif; ?>
        <details><summary>FMInside ohne bestätigte Zuordnung · <?=count($unresolved)?></summary>
            <ul><?php foreach ($unresolved as $match): ?>
                <li><?=$e($match['source']['name'])?> · <?=$e(match ($match['status']) {
                    'conflict'=>'Quellenkonflikt','ambiguous'=>'Mehrdeutig','incomplete'=>'Identitätsdaten unvollständig',
                    default=>'Kein bestätigter Treffer im Transfermarkt-Kader'
                })?>
                <?php if (!empty($match['candidates'])): ?> · <?=$e(implode(', ',$match['candidates']))?><?php endif; ?></li>
            <?php endforeach; ?></ul>
        </details>
        <details><summary>Übersprungene Spieler und Gründe</summary>
            <ul><?php foreach ($preview['unique'] as $row): if ($row['selectable']) continue; ?>
                <li><?=$e($row['name'])?> · <?=$e($labels[$row['import_status']]??$dash)?></li>
            <?php endforeach; ?></ul>
        </details>
    </section>
    <input type="hidden" name="tm_selection_complete" value="1">
    <div class="tg-pv-footer">
        <output data-tg-selection-count aria-live="polite"></output>
        <div class="tg-pv-actions">
            <a class="btn btn-outline-secondary" href="index.php?site=teamsgenerator#tm-subimport">Zurück</a>
            <button class="btn btn-outline-secondary" type="button" data-tg-dialog="cancel">Import abbrechen</button>
            <?php if (!empty($admin['r_admin']) && !empty($family['existing']) && !empty($preview['position_updates'])): ?>
                <button class="btn btn-outline-secondary" type="submit" name="tm_positions_only" value="1" formnovalidate>Nur Nebenpositionen aktualisieren</button>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit">Vereinsimport bestätigen</button>
        </div>
    </div>
    <dialog data-tg-modal="confirm" aria-labelledby="tg-confirm-title">
        <h3 id="tg-confirm-title" data-tg-confirm-title>Vereinsimport bestätigen</h3>
        <p data-tg-confirm-count></p>
        <p data-tg-confirm-identities></p>
        <div class="tg-pv-actions">
            <button type="button" class="btn btn-outline-secondary" data-tg-close>Weiter prüfen</button>
            <button type="button" class="btn btn-primary" data-tg-final>Jetzt importieren</button>
        </div>
    </dialog>
    <dialog data-tg-modal="cancel" aria-labelledby="tg-cancel-title">
        <h3 id="tg-cancel-title">Import abbrechen?</h3>
        <p>Die Auswahl dieser Vorschau geht verloren.</p>
        <div class="tg-pv-actions">
            <button type="button" class="btn btn-outline-secondary" data-tg-close>Weiter prüfen</button>
            <a class="btn btn-primary" href="index.php?site=teamsgenerator">Import abbrechen</a>
        </div>
    </dialog>
</form>
<script src="js/teamsgenerator-club-preview.js?v=<?=$assetVersion('js/teamsgenerator-club-preview.js')?>" defer></script>
