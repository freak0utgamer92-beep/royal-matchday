<?php
$fmCounts=array_count_values(array_column($fmMatches,'status'));
$fmLinked=count(array_filter($fmMatches,static fn($match)=>$match['confirmed_link']??false));
$outsideMatches=array_filter($fmMatches,static fn($match)=>$match['status']==='outside');
$rosterMatches=array_diff_key($fmMatches,$outsideMatches);
$missingIdentityBySquad=[];
foreach ($fmMatches as $match) {
    if ($match['status']!=='incomplete') continue;
    $category=$match['source']['source_squad']??'unknown';
    $missingIdentityBySquad[$category]=($missingIdentityBySquad[$category]??0)+1;
}
$categoryLabels=['pro'=>'Profis','loan'=>'Verliehen','reserve'=>'Reserve','youth'=>'Jugend','other'=>'Sonstige','unknown'=>'Unbekannt'];
$fmShowAttributes=$fmSettings['mode']==='new';
$fmProfileCount=count(array_filter($fmMatches,static fn($match)=>!empty($match['source']['attributes'])));
$failed=$fmInput['profile_queue']['failed']??[];
$fmt=static fn($value):string=>PlayerRatingService::format(is_numeric($value)?(float)$value:null);
$fmPotential=static fn(array $source):string=>!isset($source['potential_min'])?'—':
    ($source['potential_min']===$source['potential_max']?$fmt($source['potential_min']):$fmt($source['potential_min']).'–'.$fmt($source['potential_max']));
?>
<section class="ac-settings-card tg-source-card">
    <h3>FMInside-Importvorschau</h3>
    <?php if ($fmSettings['mode']==='reference'): ?>
    <p class="alert alert-info">Stärke und Potenzial werden als externe Referenz gespeichert. Die aktuellen RMD-Werte bleiben erhalten.</p>
    <?php endif; ?>
    <?php foreach ($fmInput['sources'] as $fmSquad=>$fmSource): ?>
        <p><strong><?=acEsc(PlayerDataEngineService::SQUADS[$fmSquad])?></strong> · <a href="<?=acEsc($fmSource['url'])?>" target="_blank" rel="noopener noreferrer"><?=acEsc($fmSource['edition'])?></a>
        · <?=(int)$fmSource['count']?> eindeutige Spieler
        · <?=(int)($fmSource['duplicates']??0)?> doppelte Zeilen
        · <?=(int)($fmSource['excluded']??0)?> ausgeschlossene Zeilen</p>
        <?php if (!empty($fmSource['categories'])): ?><p><?=acEsc(implode(' · ',array_map(
            static fn($category,$count)=>$categoryLabels[$category].' '.$count,
            array_keys($fmSource['categories']),$fmSource['categories'])))?></p><?php endif; ?>
        <?php if ($fmSettings['facilities'] && !empty($fmInput['facilities'][$fmSquad])): ?>
        <p>Infrastruktur · <?=acEsc(implode(' · ',array_map(
            static fn($key,$value)=>(['training'=>'Training','youth'=>'Jugend','recruitment'=>'Rekrutierung','coaching'=>'Jugendtrainer'][$key]??$key).' '.$value['value'],
            array_keys($fmInput['facilities'][$fmSquad]),$fmInput['facilities'][$fmSquad])))?></p>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php foreach ($fmInput['warnings'] as $warning): ?><p class="alert alert-warning"><?=acEsc($warning)?></p><?php endforeach; ?>
    <p><?=count($fmMatches)?> eindeutig erkannte Quellen-IDs · <?=$fmLinked?> bestehende Verknüpfungen ·
        <?=max(0,(int)($fmCounts['matched']??0)-$fmLinked)?> neue Zuordnungen ·
        <?=count($outsideMatches)+(int)($fmCounts['pool']??0)?> ohne Treffer im gewählten RMD-Kader ·
        <?=(int)($fmCounts['incomplete']??0)?> fehlende Identitätsdaten ·
        <?=(int)($fmCounts['conflict']??0)?> Widersprüche ·
        <?=(int)(($fmCounts['review']??0)+($fmCounts['ambiguous']??0)+($fmCounts['conflict']??0)+($fmCounts['incomplete']??0))?> zu prüfen</p>
    <p><?=count(array_filter($rosterMatches,static fn($match)=>!empty($match['missing_profile'])))?> Quellen mit Kaderbezug ohne Geburtsdatum ·
        <?=(int)($fmCounts['review']??0)?> Zuordnungsvorschläge · <?=(int)($fmCounts['ambiguous']??0)?> mehrdeutig</p>
    <?php if (!empty($fmPlan['withoutSource'])): ?>
        <details><summary><?=count($fmPlan['withoutSource'])?> Kaderspieler ohne zugeordnete Quelle</summary>
            <p><?=acEsc(implode(' · ',$fmPlan['withoutSource']))?></p>
        </details>
    <?php endif; ?>
    <?php if ($missingIdentityBySquad): ?>
    <p>Fehlende Identitätsdaten nach Quellbereich · <?=acEsc(implode(' · ',array_map(
        static fn($category,$count)=>($categoryLabels[$category]??$category).' '.$count,
        array_keys($missingIdentityBySquad),$missingIdentityBySquad)))?></p>
    <?php endif; ?>
    <?php if ($outsideMatches): ?>
    <details><summary><?=count($outsideMatches)?> Spieler außerhalb des <?= $fmShowAttributes?'aktuellen Transfermarkt-Kaders':'gewählten RMD-Kaders' ?></summary>
        <ul><?php foreach ($outsideMatches as $external): $source=$external['source']; ?>
            <li><a href="<?=acEsc($source['url'])?>" target="_blank" rel="noopener noreferrer"><?=acEsc($source['name'])?></a>
                <?php if (!empty($source['source_team'])): ?> · <?=acEsc($source['source_team'])?><?php endif; ?></li>
        <?php endforeach; ?></ul>
    </details>
    <?php endif; ?>
    <?php if ($rosterMatches): ?>
    <?php if ($fmShowAttributes): ?>
    <p><?=$fmProfileCount?> von <?=count($fmMatches)?> Spielern mit Originalattributen. RMD berechnet fehlende Attribute lokal.</p>
    <?php endif; ?>
    <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>Übernehmen</th><th>Spieler und Quelle</th><th>RMD-Verein</th>
            <th>Stärke · bisher / FM-Rohwert / RMD-Ziel / RMD-Basis</th><th>Potenzial · bisher / FM / neu</th><?php if ($fmShowAttributes): ?><th>Attribute</th><?php endif; ?><th>Zuordnung</th></tr></thead>
        <tbody>
        <?php foreach ($rosterMatches as $fmId=>$match):
            $source=$match['source'];$target=$match['target'];$row=$target['row']??[];
            $youth=($target['scope']??'')==='youthplayer';
            $strength=$youth?'strength':'w_staerke';
            $after=$match['after'];
            $plannedNew=$fmShowAttributes && $target && !$target['id'];
            $confirmable=$fmShowAttributes && $match['status']==='matched';
            $group=acEsc($target['tm_squad']??'');
            $birthday=($target['tm_birth']??'')?:($source['birthday']??'')?:($row['geburtstag']??'')?:'Geburtsdatum fehlt';
            $mapped=$fmShowAttributes?FMInsideImportService::mapPublicAttributes(
                array_map(static fn($v)=>$v['display'],$source['attributes']??[]),($row['position_main']??'')?:'ZM'):[];
            $derived=count(array_filter($mapped,static fn($entry)=>$entry['type']==='RMD-Formel'));
            $generation=$match['generation']??null;
            $ratingDetails=$match['rating_item']['rating']??$match['rating_details']??null;
        ?>
        <tr>
            <td><?php if ($target): ?>
                <label><input type="checkbox" name="fm_take[<?=acEsc($fmId)?>]" value="1" <?=in_array($match['status'],['matched','review'],true)?'checked':''?>
                    <?php if ($fmShowAttributes): ?>data-tg-choice="source" data-tg-squad="<?=$group?>"<?php endif; ?>> Auswählen</label>
                <?php if ($confirmable || $match['status']==='review'): ?>
                    <label><input type="checkbox" name="fm_confirm_match[<?=acEsc($fmId)?>]" value="1"
                        <?php if ($fmShowAttributes): ?>data-tg-choice="identity" data-tg-squad="<?=$group?>"<?php endif; ?>
                        <?= $confirmable?'data-tg-trusted checked':'' ?>> Identität bestätigt</label>
                    <?php if ($fmShowAttributes && !$confirmable): ?><small data-tg-manual-confirmed hidden>Manuell bestätigt</small><?php endif; ?>
                <?php endif; ?>
            <?php else: ?>—<?php endif; ?></td>
            <td><?php if (!empty($row['picture'])): ?><img src="../uploads/player/<?=rawurlencode(basename($row['picture']))?>" alt="" width="36" height="36"><?php endif; ?>
                <strong><?=acEsc($source['name'])?></strong><?php if (!empty($source['full_name']) && $source['full_name']!==$source['name']): ?><br><?=acEsc($source['full_name'])?><?php endif; ?><br><?=acEsc($birthday)?> · <?=acEsc(($source['nation']??'')?:($row['nation']??'—'))?><br>
                <?php if ($fmShowAttributes && !empty($target['tm_birth'])): ?><small>Geburtsdatum von Transfermarkt</small><br><?php endif; ?>
                <a href="<?=acEsc($source['url'])?>" target="_blank" rel="noopener noreferrer">FMInside-Profil</a>
                <?php if (!empty($source['source_team'])): ?> · <?=acEsc($source['source_team'])?><?php elseif (!empty($source['source_club'])): ?>
                    · <a href="<?=acEsc($source['source_club'])?>" target="_blank" rel="noopener noreferrer">FMInside-Verein</a>
                <?php endif; ?>
            </td>
            <td><?=acEsc($row['club_name']??'—')?></td>
            <td><?=acEsc($fmt($row[$strength]??null))?> / <?=acEsc($fmt($source['strength']??null))?>
                / <?=acEsc($fmt($ratingDetails['target']??($plannedNew?($generation['target']??null):null)))?>
                / <?=acEsc($fmt($after[$strength]??($plannedNew?($generation['score']??null):null)))?>
                <?php if ($ratingDetails): ?>
                <details><summary>Bewertungsdetails</summary>
                    <?php require __DIR__.'/player-rating-evidence.php'; ?>
                </details>
                <?php endif; ?>
                <?php if (!empty($match['rating_reason'])): ?><small><?=acEsc($match['rating_reason'])?></small><?php endif; ?>
            </td>
            <td><?=acEsc($fmt($row['potenzial']??null))?> / <?=acEsc($fmPotential($source))?>
                / <?=acEsc($fmt($after['potenzial']??$ratingDetails['potential']['potential']??null))?></td>
            <?php if ($fmShowAttributes): ?><td><?=count($source['attributes']??[])?> Originale · <?=$derived?> berechenbar
                <?php if ($generation): ?>
                    <br>RMD <?=acEsc($generation['score'])?> / Ziel <?=acEsc($generation['target'])?>
                    <?php if (!empty($generation['conflict'])): ?>
                        <br><strong>Attributkonflikt · Profil benötigt eine Prüfung</strong>
                    <?php endif; ?>
                    <details><summary>RMD-Attributprofil</summary>
                        <?php if (!empty($generation['role_label'])): ?><p><?=acEsc($generation['role_label'])?></p><?php endif; ?>
                        <?php foreach (array_slice($generation['flags']??[],0,6) as $flag): ?><div><?=acEsc($flag)?></div><?php endforeach; ?>
                        <dl><?php foreach ($generation['values']??[] as $column=>$value): ?>
                            <dt><?=acEsc(str_starts_with($column,'ga_')?PlayerGlobalAttributeService::getAttributeLabelDe(substr($column,3)):$column)?></dt>
                            <dd><?=acEsc($row[$column]??'—')?> → <?=acEsc($value)?> · <?=acEsc($generation['origins'][$column])?></dd>
                        <?php endforeach; ?></dl>
                    </details>
                <?php endif; ?>
                <?php if ($mapped || $after): ?><details><summary>Werte vergleichen</summary><dl>
                    <?php foreach ($mapped as $field):
                        $column=$field['column'];$next=$after[$column]??($plannedNew && $fmSettings['attributes']?$field['value']:null)??$row[$column]??'—'; ?>
                    <dt><?=acEsc($column)?> · <?=acEsc($field['type'])?></dt>
                    <dd><?=acEsc($row[$column]??'—')?> → <?=acEsc($next)?> <small>Quelle <?=acEsc($field['value'])?></small></dd>
                    <?php endforeach; ?>
                    <?php foreach ($source['attributes']??[] as $name=>$value): ?>
                    <dt><?=acEsc($name)?> · FMInside</dt><dd><?=acEsc($value['display'])?></dd>
                    <?php endforeach; ?>
                </dl></details><?php elseif (!$generation): ?><br><?=acEsc($failed[$fmId]??'Keine Attributänderung vorgesehen')?><?php endif; ?>
            </td><?php endif; ?>
            <td><?=acEsc(['matched'=>!empty($match['confirmed_link'])?'Bestehende Verknüpfung':(!empty($match['name_variant'])?'Namensvariante erkannt':'Identität automatisch erkannt'),'review'=>'Identität einzeln prüfen','pool'=>$fmSettings['pool']?'Player Data Pool':'Keine Übernahme','ambiguous'=>'Mehrdeutig','conflict'=>'Geburtsdaten oder bestehende Verknüpfung widersprechen sich','outside'=>'Verknüpft außerhalb des gewählten Kaders','incomplete'=>'Identitätsdaten fehlen'][$match['status']])?>
                <?php if (in_array($match['status'],['ambiguous','conflict'],true)): ?><br><?=acEsc(implode(', ',$match['candidates']))?><?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
