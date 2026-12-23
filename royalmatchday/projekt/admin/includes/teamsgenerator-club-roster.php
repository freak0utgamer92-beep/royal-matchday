<?php
$filters=['all'=>'Alle Spieler','ready'=>'Importbereit','existing'=>'Bereits im Bestand','fm'=>'FMInside-Bewertung',
    'fallback'=>'RMD-Fallback','zero'=>'Ohne veröffentlichten Marktwert','review'=>'Identitätsprüfung erforderlich','skipped'=>'Übersprungen'];
$numeric=['age','market','fm','fmp','rmd','rmdp'];
$sourcesByIndex=array_values($team['context']['squad']??[]);
$optional=['position','age','nation','market','fm','fmp','rmdp','status'];
?>
<section class="tg-pv-card" id="tg-panel-<?=(int)$teamId?>" role="tabpanel" aria-labelledby="tg-tab-<?=(int)$teamId?>" data-tg-roster="<?=$e($squad)?>" hidden>
    <h3><?=$e($team['name'])?></h3>
    <p class="tg-pv-muted">Transfermarkt-ID <?=(int)$teamId?> · <?=$ready?> importbereit · <?=count($rows)?> im Quellkader</p>
    <?php $bulk($squad,(bool)$fmSettings); ?>
    <div class="tg-pv-tools">
        <label><span>Spieler oder Quellen-ID</span><input type="search" class="form-control" data-tg-search placeholder="Name, Transfermarkt-ID oder FMInside-ID"></label>
        <label><span>Filter</span><select class="form-select" data-tg-filter>
            <?php foreach ($filters as $key=>$label): ?><option value="<?=$e($key)?>"><?=$e($label)?></option><?php endforeach; ?>
        </select></label>
        <details><summary>Spalten</summary><div>
            <?php foreach ($optional as $key): ?><label>
                <input type="checkbox" data-tg-column="<?=$e($key)?>" checked> <span><?=$e($columns[$key])?></span>
                <button type="button" class="tg-pv-move" data-tg-move="<?=$e($key)?>" data-direction="-1" aria-label="<?=$e($columns[$key].' nach links')?>">←</button>
                <button type="button" class="tg-pv-move" data-tg-move="<?=$e($key)?>" data-direction="1" aria-label="<?=$e($columns[$key].' nach rechts')?>">→</button>
            </label><?php endforeach; ?>
            <button type="button" class="btn btn-outline-secondary" data-tg-columns-reset>Standardspalten</button>
        </div></details>
        <label><span>Tabellenansicht</span><select class="form-select" data-tg-density>
            <option value="standard">Standard</option><option value="compact">Kompakt</option>
        </select></label>
        <button type="button" class="btn btn-outline-secondary" data-tg-export>CSV exportieren</button>
    </div>
    <output class="tg-pv-muted" data-tg-result-count aria-live="polite"></output>
    <div class="tg-pv-scroll" tabindex="0" aria-label="Spielertabelle <?=$e($team['name'])?>">
        <table class="tg-pv-table" data-ac-custom-table>
            <thead><tr><?php foreach ($columns as $key=>$label): ?>
                <th scope="col" data-tg-cell="<?=$e($key)?>" <?=in_array($key,$numeric,true)?'class="tg-pv-number"':''?>>
                    <?php if (in_array($key,['take','details'],true)): ?><?=$e($label)?>
                    <?php else: ?><button type="button" data-tg-sort="<?=$e($key)?>" <?=in_array($key,$numeric,true)?'data-tg-numeric':''?>><?=$e($label)?><span aria-hidden="true"> ↕</span></button><?php endif; ?>
                </th>
            <?php endforeach; ?></tr></thead>
            <?php foreach ($rows as $index=>$row):
                $tmSource=$sourcesByIndex[$index]??[];
                $association=$row['association'];
                $fm=$association['source']??[];
                $confirmed=(bool)$association;
                $problem=$rowProblem($row);
                $status=$row['import_status'];
                $position=explode(' / ',$row['positions'])[0];
                $nations=array_values(array_filter($tmSource['nations']??[$tmSource['nation']??'']));
                $age=$tmSource['age']??null;
                $market=$row['market_value'];
                $marketText=$market>=1000000?rtrim(rtrim(number_format($market/1000000,2,',',''),'0'),',').' Mio. €'
                    :($market>=1000?number_format($market/1000,$market%1000?1:0,',','.').' Tsd. €':$market.' €');
                $teamParsed=$team['context']['parsed'];
                $profileHref=(string)($tmSource['profile_href']??'');
                $tmUrl=str_starts_with($profileHref,'/') && !str_starts_with($profileHref,'//')
                    ?($teamParsed['base_host']??'https://www.transfermarkt.de').$profileHref:$profileHref;
                if ($row['tm']<1 || ExternalPlayerIdentityService::transfermarktIdFromUrl($tmUrl)!==$row['tm']) {
                    $tmUrl=$row['tm']>0?'https://www.transfermarkt.de/-/profil/spieler/'.$row['tm']:'';
                }
                $portrait=(string)($tmSource['portrait_url']??'');
                $portraitParts=parse_url($portrait);
                if (($portraitParts['scheme']??'')!=='https'
                    || !in_array(strtolower($portraitParts['host']??''),['img.a.transfermarkt.technology','tmssl.akamaized.net'],true)) $portrait='';
                $fmpMin=$fm['potential_min']??null;
                $fmpMax=$fm['potential_max']??null;
                $fmpText=$rating($fmpMin).($fmpMin!==null && $fmpMax!==null && (float)$fmpMin!==(float)$fmpMax?'–'.$rating($fmpMax):'');
                $active=$row['current']?'current':($confirmed && $row['rated']?'fm':'fallback');
                $plans=$row['current']?['current'=>$row['current']]:array_filter(['fallback'=>$row['fallback'],'fm'=>$row['rated']]);
                $identityLabel=$association?($association['status']==='review'?'Zuordnungsvorschlag'
                    :($association['name_variant']?'Namensvariante erkannt':'Eindeutig zugeordnet')):($problem?:$dash);
                $detailId='tg-detail-'.(int)$teamId.'-'.(int)$index;
                $summaryLabel=$labels[$status]??$dash;
            ?>
            <tbody data-tg-player <?=$problem?'data-tg-problem':''?> data-tg-status="<?=$e($status)?>" data-tg-market="<?=$market?>" data-tg-tm="<?=$row['tm']?>"
                <?=$association && isset($fm['strength'])?'data-tg-fm-rated':''?> data-tg-fm="<?=$e($association['id']??'')?>" data-tg-name="<?=$e($row['name'])?>">
                <tr class="tg-pv-player">
                    <td data-tg-cell="take">
                        <?php if ($row['selectable']): ?><input type="checkbox" name="tm_take[<?=(int)$teamId?>][<?=$row['tm']?>]" value="1"
                            data-tg-choice="roster" data-tg-squad="<?=$e($squad)?>" checked aria-label="<?=$e($row['name'].' auswählen')?>">
                        <?php else: ?><?=$dash?><?php endif; ?>
                    </td>
                    <th scope="row" data-tg-cell="player" data-tg-value="<?=$e($row['name'])?>">
                        <span class="tg-pv-person"><?php if ($portrait): ?><img src="<?=$e($portrait)?>" loading="lazy" alt="" width="34" height="34"><?php endif; ?>
                        <span><?=$e($row['name'])?></span></span>
                    </th>
                    <td data-tg-cell="position" data-tg-value="<?=$e($position)?>">
                        <?php foreach ($row['position_variants'] as $variant=>$variantPositions): ?>
                            <span data-tg-positions="<?=$variant?>" <?=($confirmed?'fm':'fallback')===$variant?'':'hidden'?>>
                                <?=$e(implode(' / ',array_map(static fn($pos)=>$pos==='T'?'TW':$pos,$variantPositions)))?>
                            </span>
                        <?php endforeach; ?>
                    </td>
                    <td data-tg-cell="age" data-tg-value="<?=$e($age??'')?>"><?=$e($age??$dash)?></td>
                    <td data-tg-cell="nation" data-tg-value="<?=$e(implode(', ',$nations))?>">
                        <?php foreach (PlayerNationalityService::flags($nations) as $flag):
                            if ($flag['path']): ?>
                                <img src="../img/<?=$e($flag['path'])?>" alt="<?=$e($flag['label'])?>" title="<?=$e($flag['label'])?>" width="20" height="14" loading="lazy">
                            <?php else: ?><span><?=$e($flag['label'])?></span><?php endif; ?>
                        <?php endforeach; if (!$nations) echo $dash; ?>
                    </td>
                    <td class="tg-pv-number" data-tg-cell="market" data-tg-value="<?=$market?>"><?=$e($marketText)?></td>
                    <?php foreach (['fm'=>[$fm['strength']??null,$rating($fm['strength']??null)],'fmp'=>[$fmpMin,$fmpText]] as $key=>[$value,$formatted]): ?>
                        <td class="tg-pv-number" data-tg-cell="<?=$key?>"><span data-tg-fm-only data-tg-value="<?=$e($value??'')?>" <?=$confirmed?'':'hidden'?>><?=$e($formatted)?></span>
                            <span data-tg-no-fm <?=$confirmed?'hidden':''?>><?=$dash?></span></td>
                    <?php endforeach; ?>
                    <?php foreach (['rmd'=>'strength','rmdp'=>'potential'] as $key=>$field): ?>
                        <td class="tg-pv-number tg-pv-rmd" data-tg-cell="<?=$key?>">
                            <?php foreach ($plans as $variant=>$plan): ?>
                                <strong data-tg-rating="<?=$variant?>" data-tg-value="<?=$e($plan[$field]??'')?>" <?=$active===$variant?'':'hidden'?>><?=$e($rating($plan[$field]??null))?></strong>
                            <?php endforeach; if (!$plans) echo $dash; ?>
                        </td>
                    <?php endforeach; ?>
                    <td data-tg-cell="status" data-tg-value="<?=$e($summaryLabel)?>">
                        <span class="tg-pv-status" data-status="<?=$e($status)?>"><?=$e($summaryLabel)?></span>
                        <?php if ($association): ?><label class="tg-pv-identity">
                            <input type="checkbox" name="fm_confirm_match[<?=$e($association['id'])?>]" value="1"
                                data-tg-choice="identity" data-tg-squad="<?=$e($squad)?>" checked
                                aria-label="<?=$e('Identität von '.$row['name'].' bestätigen')?>"> Identität
                        </label><?php endif; ?>
                        <?php if ($problem && $row['selectable']): ?><small class="tg-pv-problem"><?=$e($problem)?></small><?php endif; ?>
                        <?php if ($row['fallback']): ?><small data-tg-rating="fallback" <?=$active==='fallback'?'':'hidden'?>>RMD-Fallback</small><?php endif; ?>

                    </td>
                    <td data-tg-cell="details"><button type="button" class="tg-pv-expand" data-tg-expand aria-expanded="false"
                        aria-controls="<?=$detailId?>" aria-label="<?=$e('Details zu '.$row['name'])?>"><span aria-hidden="true">⌄</span></button></td>
                </tr>
                <tr id="<?=$detailId?>" data-tg-detail hidden><td colspan="<?=count($columns)?>">
                    <?php require __DIR__.'/teamsgenerator-club-player-details.php'; ?>
                </td></tr>
            </tbody>
            <?php endforeach; ?>
            <tbody data-tg-empty hidden><tr><td colspan="<?=count($columns)?>">Keine Spieler für diese Auswahl.</td></tr></tbody>
        </table>
    </div>
</section>
