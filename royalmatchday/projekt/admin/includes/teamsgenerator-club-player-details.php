<?php
$displayDate=static fn(?string $date):string=>$date && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$parts)
    ?$parts[3].'.'.$parts[2].'.'.$parts[1]:($date?:'—');
$loan=$row['loan_note'];
$loanParent=$loanReturn=$dash;
if (preg_match('/^(?:Leihspieler von|On loan from):\s*([^;]+)(?:;\s*(?:Rückkehr|Return):\s*(.+))?/u',$loan,$loanParts)) {
    $loanParent=trim($loanParts[1]);
    $loanReturn=trim($loanParts[2]??'')?:$dash;
}

$fallbackReason=$association?'FMInside-Identität erfordert eine Bestätigung.':'Keine eindeutige FMInside-Bewertung für diesen Spieler verfügbar.';
$fields=static function(array $entries)use($e,$dash):void { ?>
    <dl><?php foreach ($entries as $label=>$value): ?><dt><?=$e($label)?></dt><dd><?=$e($value??$dash)?></dd><?php endforeach; ?></dl>
<?php };
?>
<div class="tg-pv-details">
    <div class="tg-pv-detail-grid">
        <section>
            <h4>Persönliche Daten</h4>
            <?php if ($portrait): ?><img class="tg-pv-detail-photo" src="<?=$e($portrait)?>" width="60" height="60" loading="lazy" alt=""><?php endif; ?>
            <?php $fields(['Name'=>($fm['full_name']??'')?:$row['name'],'Geburtsdatum'=>$displayDate($row['birthday']),
                'Alter'=>$age,'Nationalitäten'=>$nations?implode(', ',$nations):null,
                'Größe'=>!empty($tmSource['groesse'])?(int)$tmSource['groesse'].' cm':null,'Starker Fuß'=>$tmSource['starker_fuss']??null,
                'Hauptposition'=>$position]); ?>
            <dl><dt>Nebenpositionen</dt><dd>
                <?php foreach ($row['position_variants'] as $variant=>$variantPositions): ?>
                    <span data-tg-positions="<?=$variant?>" <?=($confirmed?'fm':'fallback')===$variant?'':'hidden'?>>
                        <?=$e(implode(' / ',array_slice($variantPositions,1))?:$dash)?>
                    </span>
                <?php endforeach; ?>
            </dd></dl>
        </section>
        <section>
            <h4>Verein und Vertrag</h4>
            <?php $fields(['Verein'=>$clubName,'Mannschaft'=>$team['name'],'Vertragsbeginn'=>$displayDate($tmSource['transfermarkt_contract_start']??null),
                'Vertragsende'=>$displayDate($row['contract_end']),'Leihstatus'=>$loan?:'Keine Leihe in der Quelle vermerkt',
                'Stammverein'=>$loanParent,'Leihrückkehr'=>$loanReturn,'Marktwert'=>number_format($market,0,',','.').' €']); ?>
            <?php if (!$market): ?><p>Kein veröffentlichter Marktwert. Neu importierte Spieler starten bei 0 €.</p><?php endif; ?>
        </section>
        <section>
            <h4>Quellen und Identität</h4>
            <dl>
                <dt>Transfermarkt-ID</dt><dd><?php if ($tmUrl): ?><a href="<?=$e($tmUrl)?>" target="_blank" rel="noopener noreferrer"><?=$row['tm']?></a><?php else: ?><?=$dash?><?php endif; ?></dd>
                <dt>FMInside-ID</dt><dd><?php if ($association): ?><a href="<?=$e($fm['url'])?>" target="_blank" rel="noopener noreferrer"><?=$e($association['id'])?></a><?php else: ?><?=$dash?><?php endif; ?></dd>
                <dt>Erkannte Identität</dt><dd><?=$e($fm['name']??$dash)?></dd>
                <dt>Zuordnungsstatus</dt><dd><?=$e($identityLabel)?></dd>
                <dt>Transfermarkt-Profil</dt><dd><?=$e($row['profile_state'])?></dd>
                <dt>Quelldaten</dt><dd><?=$row['birthday']?'Geburtsdatum vorhanden':'Geburtsdatum fehlt'?> · <?=count($fm['attributes']??[])?> FMInside-Originalattribute</dd>
            </dl>
        </section>
        <section>
            <h4>Bewertung</h4>
            <?php if ($association): ?>
                <?php $fields(['FMInside-Originalstärke'=>$rating($fm['strength']),'FMInside-Originalpotenzial'=>$fmpText]); ?>
            <?php endif; ?>
            <?php foreach ($plans as $variant=>$plan):
                $state=json_decode((string)($plan['columns'][GamePlayerDevelopmentService::STATE]??''),true)?:[];
                $trace=$state['initial_rating']??[];
            ?>
                <div data-tg-rating="<?=$variant?>" <?=$active===$variant?'':'hidden'?>>
                    <?php $fields(['RMD-Ausgangsstärke'=>$rating($plan['target']),'Finale RMD-Stärke'=>$rating($plan['strength']),
                        'Finales RMD-Potenzial'=>$rating($plan['potential']),'Bewertungsquelle'=>match($variant) {
                            'fm'=>'FMInside und RMD-Bewertung','fallback'=>'RMD-Fallback · '.$plan['competition'],default=>'Bestandswerte'
                        }]); ?>
                    <?php if ($variant==='fallback'): ?><p><?=$e($fallbackReason)?></p><?php endif; ?>
                    <?php if (!empty($trace['status'])): ?><p>Datenqualität · <?=$e($trace['status'])?></p><?php endif; ?>
                    <?php foreach (['market_adjustment'=>'Marktwertkorrektur','performance_adjustment'=>'Leistungskorrektur','fm_delta'=>'Abweichung vom FMInside-Rohwert'] as $key=>$label): ?>
                        <?php if (isset($trace[$key])): ?><p><?=$e($label)?> · <?=$e($rating($trace[$key]))?></p><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; if (!$plans) echo '<p>'.$dash.'</p>'; ?>
        </section>
    </div>
    <?php foreach ($plans as $variant=>$plan):
        $attributes=array_filter($plan['columns'],static fn($column)=>str_starts_with($column,'ga_'),ARRAY_FILTER_USE_KEY);
        if (!$attributes) continue; ?>
        <section data-tg-rating="<?=$variant?>" <?=$active===$variant?'':'hidden'?>>
            <h4>RMD-Attributprofil</h4>
            <div class="tg-pv-detail-grid tg-pv-attributes">
                <?php foreach (PlayerGlobalAttributeService::getCategoryOrder() as $category):
                    $keys=array_filter(PlayerGlobalAttributeService::getCategoryAttributes($category),
                        static fn($key):bool=>isset($attributes['ga_'.$key]));
                    if (!$keys) continue; ?>
                    <section><h5><?=$e(PlayerGlobalAttributeService::getCategoryLabelDe($category))?></h5>
                        <?php foreach ($keys as $key): $value=(int)$attributes['ga_'.$key]; ?>
                            <div><span><?=$e(PlayerGlobalAttributeService::getAttributeLabelDe($key))?></span>
                                <progress max="100" value="<?=$value?>" aria-hidden="true"></progress><b><?=$value?></b></div>
                        <?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
