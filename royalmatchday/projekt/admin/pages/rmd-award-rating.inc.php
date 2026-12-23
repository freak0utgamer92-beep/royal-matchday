<?php
$catalogue=RmdAwardRatings::draftPolicy($ceremonyPolicy);
$definitions=HallOfFameService::getAwardDefinitions();
$labels=RmdAwardCeremony::newLabels()+RmdCommunityAwards::CATEGORIES+array_column($definitions,'name','code');
$ratingCode=is_string($_GET['rating_award']??null)?$_GET['rating_award']:'ballon_dor';
$rule=$catalogue['awards'][$ratingCode]??$catalogue['awards']['ballon_dor'];
$groupNames=['TW'=>'Torwart','IV'=>'Innenverteidiger','AV'=>'Außenverteidiger','ZDM'=>'Defensives Mittelfeld',
    'ZM'=>'Zentrales Mittelfeld','ZOM'=>'Offensives Mittelfeld','FL'=>'Flügelspieler','ST'=>'Stürmer'];
$matrixGroup=is_string($_GET['rating_group']??null)?$_GET['rating_group']:'TW';
if (!isset($groupNames[$matrixGroup])) $matrixGroup='TW';
$previewCycle=(int)($_GET['rating_preview']??0);
$previewLeague=(int)($_GET['rating_league']??0);
$ratedPreview=null;
$previewRule=$rule;
$coverage=[];
$leagues=$query('SELECT id,name FROM liga WHERE is_reserve=0 ORDER BY name,id');
$leagueIds=array_column($leagues,'name','id');
if ($previewCycle && isset($seasonIds[$previewCycle]) && RmdAwardRatings::ready($db)) {
    $forLeague=$rule['scope']==='league';
    $league=$forLeague && isset($leagueIds[$previewLeague])?$previewLeague:0;
    $season=(int)($query('SELECT MIN(id) AS season FROM saison WHERE season_cycle_id=? AND (?=0 OR liga_id=?)',
        [$previewCycle,$league,$league])[0]['season']??0);
    if ($season && (!$forLeague || $league)) {
        $policy=RmdAwardRatings::policy($db,$previewCycle,$ceremonyPolicy)??$catalogue;
        $previewRule=$policy['awards'][$rule['code']];
        $data=RmdAwardRatings::season($db,$previewCycle,$season,$league,$policy,$previewRule['competition']==='liga');
        $coverage=['players'=>count($data['scorers']),'positions'=>count($data['positions']),
            'minutes'=>RmdAwardRatings::minimum($previewRule,$data['games'])];
        if ($previewRule['metric']!=='legacy' && $previewRule['enabled']) {
            $ratedPreview=RmdAwardCeremony::ratedResult($db,$previewCycle,$season,$league,$data,$previewRule,$policy,
                $policy['formation'],[])['candidates'];
        }
    }
}
?>
<details class="ac-settings-card" id="award-bewertung" open>
    <summary>Bewertungskriterien</summary>
    <?php if (!RmdAwardRatings::ready($db)): ?>
        <p>Erforderliche Migration 202612030002 im <a href="?site=database-migrations">Migrationscenter</a> anwenden.</p>
    <?php else: ?>
        <p>Die Einstellungen gelten ab dem gewählten Saisonzyklus. Beim ersten Gala-Snapshot werden Regeln, Gewichtungen und Liga-Koeffizienten für den gesamten Zyklus festgeschrieben. Fehlende optionale Messwerte werden bei der Gewichtung übersprungen.</p>
        <form method="post" action="<?=acEsc($url)?>#award-bewertung">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Neuer Katalog ab Saisonzyklus<input type="number" name="rating_from_cycle" min="0" value="<?=(int)$ceremonyPolicy['rating_from_cycle']?>" required><small>0 verwendet die Bestandsregeln für künftige Saisonzyklen.</small></label>
                <label>Zielgröße bei kleiner Liga-Wahl<input type="number" name="rating_jury_minimum" min="3" max="100" value="<?=(int)$ceremonyPolicy['rating_jury_minimum']?>" required></label>
            </div>
            <details>
                <summary>Ligen mit neuem Award-Katalog</summary>
                <div class="ac-settings-grid">
                    <?php foreach ($leagues as $league): ?>
                        <label><input type="checkbox" name="rating_leagues[<?=(int)$league['id']?>]"
                            <?=!isset($catalogue['leagues']) || in_array((int)$league['id'],$catalogue['leagues'],true)?'checked':''?>>
                            <?=acEsc($league['name'])?></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <details>
                <summary>Goldener Schuh · Liga-Koeffizienten</summary>
                <p>Die letzte abgeschlossene Fünfjahreswertung setzt die Klassen A für die Plätze 1–5, B für 6–15 und C ab Platz 16. Tiefere Ligen sinken je Ligastufe um eine Klasse. Eine manuelle Zuordnung hat Vorrang.</p>
                <div class="ac-settings-grid">
                    <?php foreach ($leagues as $league): ?>
                        <label><?=acEsc($league['name'])?><select name="coefficients[<?=(int)$league['id']?>]">
                            <?php foreach ([0=>'Länderwertung',4=>'A · 2,0',3=>'B · 1,5',2=>'C · 1,0'] as $value=>$name): ?>
                                <option value="<?=$value?>" <?=(int)($catalogue['coefficients'][$league['id']]??0)===$value?'selected':''?>><?=acEsc($name)?></option>
                            <?php endforeach; ?>
                        </select></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <button class="btn btn-primary" name="award_operation" value="rating_policy">Saisonregeln speichern</button>
        </form>
        <h3>Award-Katalog</h3>
        <form method="get" action="index.php#award-bewertung" class="ac-settings-grid">
            <input type="hidden" name="site" value="rmd-community-awards">
            <label>Auszeichnung<select name="rating_award">
                <?php foreach (['global'=>'Golden Night','league'=>'League Awards'] as $scope=>$label): ?>
                    <optgroup label="<?=acEsc($label)?>">
                        <?php foreach ($catalogue['awards'] as $code=>$entry): if ($entry['scope']!==$scope) continue; ?>
                            <option value="<?=acEsc($code)?>" <?=$code===$rule['code']?'selected':''?>><?=acEsc($labels[$code]??$code)?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select></label>
            <label>Vorschau-Saison<select name="rating_preview"><option value="0">Keine Testberechnung</option>
                <?php foreach ($seasons as $season): ?><option value="<?=(int)$season['id']?>" <?=(int)$season['id']===$previewCycle?'selected':''?>><?=acEsc($season['name'])?></option><?php endforeach; ?>
            </select></label>
            <label>Liga für Liga-Vorschau<select name="rating_league"><option value="0">Liga auswählen</option>
                <?php foreach ($leagues as $league): ?><option value="<?=(int)$league['id']?>" <?=(int)$league['id']===$previewLeague?'selected':''?>><?=acEsc($league['name'])?></option><?php endforeach; ?>
            </select></label>
            <button class="btn" type="submit">Auswahl anzeigen</button>
        </form>
        <form method="post" action="<?=acEsc($url.'&rating_award='.$rule['code'])?>#award-bewertung">
            <?=acActionField($acCsrf)?>
            <input type="hidden" name="rating_code" value="<?=acEsc($rule['code'])?>">
            <p><?=acEsc($rule['status'])?></p>
            <label><input type="checkbox" name="rating_enabled" <?=$rule['enabled']?'checked':''?> <?=$rule['metric']==='unavailable'?'disabled':''?>> Auszeichnung aktiviert</label>
            <?php if (!in_array($rule['metric'],['unavailable','legacy'],true)): ?>
                <?php if ($rule['positions']): ?>
                    <fieldset><legend>Zugelassene Einsatzpositionen</legend><div class="ac-settings-grid">
                        <?php foreach (RmdAwardCatalogue::GROUPS as $group=>$positions): ?>
                            <div><strong><?=acEsc($groupNames[$group])?></strong>
                                <?php foreach ($positions as $position): ?>
                                    <label><input type="checkbox" name="positions[]" value="<?=acEsc($position)?>" <?=in_array($position,$rule['positions'],true)?'checked':''?>> <?=acEsc($position)?></label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div></fieldset>
                <?php endif; ?>
                <div class="ac-settings-grid">
                    <label>Vergabeverfahren<select name="mode">
                        <?php foreach (RmdAwardRatings::modes($rule) as $mode=>$text): ?><option value="<?=acEsc($mode)?>" <?=$mode===$rule['mode']?'selected':''?>><?=acEsc($text)?></option><?php endforeach; ?>
                    </select></label>
                    <label>Wettbewerbe<select name="competition">
                        <?php if ($rule['scope']==='global' && $rule['metric']!=='golden_shoe'): ?><option value="pflicht" <?=$rule['competition']==='pflicht'?'selected':''?>>Pflichtspiele</option><?php endif; ?>
                        <option value="liga" <?=$rule['competition']==='liga'?'selected':''?>>Ligaspiele</option>
                    </select></label>
                    <?php foreach (['minutes'=>['Mindestspielzeit in Minuten',0,12000],'league_pct'=>['Anteil möglicher Ligaminuten (%)',0,100],
                        'position_pct'=>['Anteil in zugelassenen Positionen (%)',0,100],'limit'=>['Maximale Kandidaten',1,30],
                        'max_age'=>['Höchstalter zum Saisonstart (0 ohne Grenze)',0,99],'appearances'=>['Mindesteinsätze',0,90]] as $key=>[$name,$min,$max]): ?>
                        <label><?=acEsc($name)?><input type="number" name="<?=acEsc($key)?>" min="<?=$min?>" max="<?=$max?>" value="<?=(int)($rule[$key]??0)?>" required></label>
                    <?php endforeach; ?>
                </div>
                <?php if ($rule['weights']): ?>
                    <fieldset><legend>Award-Gewichtung · 100 %</legend><div class="ac-settings-grid">
                        <?php foreach ($rule['weights'] as $key=>$value): ?><label><?=acEsc(RmdAwardCatalogue::CRITERIA[$key])?><input type="number" name="weights[<?=acEsc($key)?>]" min="0" max="100" value="<?=(int)$value?>" required></label><?php endforeach; ?>
                    </div></fieldset>
                <?php endif; ?>
            <?php endif; ?>
            <button class="btn btn-primary" name="award_operation" value="rating_policy">Award speichern</button>
        </form>
        <?php if ($coverage): ?>
            <h4>Testberechnung · <?=acEsc($labels[$rule['code']]??$rule['code'])?></h4>
            <p><?=$coverage['players']?> Spieler mit Spielstatistiken · <?=$coverage['positions']?> mit eindeutiger Einsatzposition · Bis zu <?=$coverage['minutes']?> Mindestminuten nach Saisongröße</p>
            <?php if ($ratedPreview): ?><ol>
                <?php foreach ($ratedPreview as $candidate): ?><li><?=acEsc($candidate['name'].' · '.$candidate['club'])?>
                    · <?=number_format($candidate['score'],2,',','.')?>
                    <?php if ($candidate['position']??null): ?> · <?=acEsc($candidate['position'])?><?php endif; ?>
                    <?php if (isset($candidate['minimum_minutes'],$candidate['minutes'])): ?> · <?=(int)$candidate['minutes']?> Min. (ab <?=(int)$candidate['minimum_minutes']?>)<?php endif; ?>
                    <?php if ($candidate['stat']??null): ?> · <?=acEsc($candidate['stat'])?><?php endif; ?>
                    <?php if ($previewRule['weights']): ?><small>
                        <?php foreach ($previewRule['weights'] as $criterion=>$weight): ?>
                            <?=acEsc(RmdAwardCatalogue::CRITERIA[$criterion])?> <?=isset($candidate['criteria'][$criterion])?number_format($candidate['criteria'][$criterion],1,',','.'):'ohne Messwert'?> ·
                        <?php endforeach; ?>
                    </small><?php endif; ?>
                </li><?php endforeach; ?>
            </ol><?php elseif ($previewRule['mode']!=='eleven'): ?><p>Für diese Regel wurden in der Testberechnung keine Kandidaten ermittelt.</p><?php endif; ?>
        <?php endif; ?>
        <h3>Positionsmatrizen</h3>
        <form method="get" action="index.php#award-bewertung">
            <input type="hidden" name="site" value="rmd-community-awards">
            <input type="hidden" name="rating_award" value="<?=acEsc($rule['code'])?>">
            <label>Positionsgruppe<select name="rating_group">
                <?php foreach ($groupNames as $group=>$label): ?><option value="<?=acEsc($group)?>" <?=$group===$matrixGroup?'selected':''?>><?=acEsc($label)?></option><?php endforeach; ?>
            </select></label>
            <button class="btn" type="submit">Matrix anzeigen</button>
        </form>
        <form method="post" action="<?=acEsc($url.'&rating_group='.$matrixGroup)?>#award-bewertung">
            <?=acActionField($acCsrf)?>
            <input type="hidden" name="matrix_group" value="<?=acEsc($matrixGroup)?>">
            <p><?=acEsc(implode(', ',RmdAwardCatalogue::GROUPS[$matrixGroup]))?> · Gesamtgewichtung 100 %</p>
            <div class="ac-settings-grid">
                <?php foreach ($catalogue['matrices'][$matrixGroup] as $key=>$value): ?>
                    <label><?=acEsc(RmdAwardCatalogue::CRITERIA[$key])?><input type="number" name="weights[<?=acEsc($key)?>]" min="0" max="100" value="<?=(int)$value?>" required></label>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-primary" name="award_operation" value="rating_policy">Positionsmatrix speichern</button>
        </form>
    <?php endif; ?>
</details>
