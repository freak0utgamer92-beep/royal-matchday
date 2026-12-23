<?php
$ccMoneyRows=RmdCompetitionRewards::overview($db,$ccText('reward_config')!==''?0:$ccCycle);
$ccFuture=RmdCompetitionRewards::overview($db);
$ccQ=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
$ccRewardId=(int)($_GET['reward_config']??0);
$ccRewardConfig=$ccRewardId?$ccQ("SELECT * FROM competition_config WHERE id=? AND
    competition_type IN ('national_cup','international_club','youth_rewards','reserve_rewards') AND competitioncore_rules IS NOT NULL",[$ccRewardId])[0]??null:null;
if ($ccRewardConfig && isset($_POST['save_rewards'])) {
    try {
        if (empty($admin['r_admin']) || !empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
            throw new DomainException('Bitte mit einem berechtigten Konto anmelden und die Eingaben bestätigen.');
        }
        TrainingCenterService::atomic($db,static function()use($ccQ,$ccRewardId) {
            $config=$ccQ('SELECT competition_type,competitioncore_rules FROM competition_config WHERE id=? FOR UPDATE',[$ccRewardId])[0];
            $rules=json_decode($config['competitioncore_rules'],true,32,JSON_THROW_ON_ERROR);
            $national=$config['competition_type']==='national_cup';
            $division=in_array($config['competition_type'],['youth_rewards','reserve_rewards'],true);
            $keys=$division?['champion','promotion']:($national?array_keys($rules['cup_prizes']):['entry','win','draw']);
            $next=[];
            foreach ($keys as $key) {
                $value=filter_var($_POST['rewards'][$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
                if ($value===false) throw new DomainException('Bitte alle Prämienbeträge prüfen.');
                $next[$key]=$value;
            }
            if ($national) $rules['cup_prizes']=$next;
            else {
                $rules=array_replace($rules,$next);
                foreach ($division?[]:['placement','rounds'] as $group) foreach ($rules[$group] as $key=>$_) {
                    $value=filter_var($_POST[$group][$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
                    if ($value===false) throw new DomainException('Bitte alle Runden- und Platzierungsprämien prüfen.');
                    $rules[$group][$key]=$value;
                }
            }
            $ccQ('UPDATE competition_config SET competitioncore_rules=?,updated_at=UNIX_TIMESTAMP() WHERE id=?',
                [json_encode($rules,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$ccRewardId]);
        });
        echo '<p role="status">Prämien für künftige Saisonstände gespeichert.</p>';
        $ccMoneyRows=RmdCompetitionRewards::overview($db);
        $ccRewardConfig=$ccQ('SELECT * FROM competition_config WHERE id=?',[$ccRewardId])[0];
    } catch (DomainException $error) { echo '<p role="alert">'.$ccE($error->getMessage()).'</p>'; }
}
$ccRewardKinds=['Profiliga','Nationaler Pokal','International','Jugendliga','Youth League','Reserve'];
$ccRewardNations=array_values(array_unique(array_filter(array_column($ccMoneyRows,'nation'))));
sort($ccRewardNations);
?>
<section class="cc-card">
    <h2>Wettbewerbsfinanzen</h2>
    <?php $ccFilters(['type'=>['Kategorie',array_combine($ccRewardKinds,$ccRewardKinds)],
        'nation'=>['Nation',array_combine($ccRewardNations,$ccRewardNations)],
        'mode'=>['Betrieb',['active'=>'Aktiv','background'=>'Hintergrund']], 'q'=>['Wettbewerb suchen',null]],'prizes'); ?>
    <p class="cc-muted">Saisonstände gelten für die gewählte Saison. Änderungen an Vorlagen gelten ab dem nächsten festgeschriebenen Saisonstand.</p>
    <?php foreach ($ccMoneyRows as $reward):
        if (($ccText('type')!=='' && $ccText('type')!==$reward['kind']) || ($ccText('nation')!=='' && $ccText('nation')!==$reward['nation'])
            || ($ccText('mode')!=='' && $ccText('mode')!==$reward['mode']) || !$ccMatch($reward['name'],$ccText('q'))) continue;
        $rules=$reward['rules']; ?>
        <details class="cc-card">
            <summary><strong><?= $ccE($reward['name']) ?></strong> · <?= $ccE($reward['nation'].' · '.$reward['kind']) ?>
                <?= isset($rules['clubs'])?' · '.(int)$rules['clubs'].' Plätze':'' ?></summary>
            <?php
                $rows=[];
                foreach (RmdCompetitionRewards::displayAwards($rules) as $label=>$amount) $rows[]=[$label,$amount?$ccMoney($amount):'Deaktiviert'];
                if (array_key_exists('placement',$rules) && !isset($rules['rounds'])) $rows[]=['Summe Platzierungsprämien',$ccMoney(array_sum($rules['placement']))];
                if (isset($rules['tv'])) $rows[]=['TV-Vertragsrahmen der Vorlage',$ccMoney($rules['tv'])];
                $ccTable(['Vergütung','Betrag'],$rows);
            ?>
            <?php if ($reward['editor']): ?><a href="<?= $ccE($reward['editor']) ?>">Prämienvorlage bearbeiten</a><?php endif ?>
        </details>
    <?php endforeach ?>
    <?php if (!in_array('Reserve',array_column($ccFuture,'kind'),true)): ?>
        <h3>Reserveligen</h3><p>Es wurden noch keine Reserveligen erstellt. Die einheitliche Prämienvorlage ist bereits eingerichtet.</p>
        <?php $reserveTemplates=[];
        foreach (array_keys(RmdCompetitionRewards::RESERVE) as $level) {
            $template=RmdCompetitionRewards::divisionTemplate($db,'reserve_rewards',$level);
            $reserveTemplates[]=[[$level.'. Reserveliga',$ccUrl('prizes',['reward_config'=>$template['id']])],
                $ccMoney($template['champion']),$template['promotion']?$ccMoney($template['promotion']):'Deaktiviert'];
        }
        $ccTable(['Spielklasse','Meisterschaft','Aufstieg'],$reserveTemplates); ?>
    <?php endif ?>
</section>
<?php if ($ccRewardConfig && !empty($admin['r_admin']) && empty($admin['r_demo'])):
    $rules=json_decode($ccRewardConfig['competitioncore_rules'],true,32,JSON_THROW_ON_ERROR);
    $national=$ccRewardConfig['competition_type']==='national_cup';
    $division=in_array($ccRewardConfig['competition_type'],['youth_rewards','reserve_rewards'],true);
    $values=$national?$rules['cup_prizes']:array_intersect_key($rules,array_flip($division?['champion','promotion']:['entry','win','draw']));
    $ccRewardFields=static function(string $group,array $rows,array $labels) use($ccE) {
        foreach ($rows as $key=>$amount) {
            echo '<label>'.$ccE($labels[$key]??('Bis Platz '.$key)).'<input required type="number" min="0" max="2147483647" name="'
                .$ccE($group.'['.$key.']').'" value="'.(int)$amount.'"></label>';
        }
    };
    ?>
    <section class="cc-card"><h2>Vorlage bearbeiten · <?= $ccE($ccRewardConfig['display_name']) ?></h2>
        <form method="post" class="cc-filters" action="<?= $ccE('?site=competition-management&view=prizes&reward_config='.$ccRewardId) ?>">
            <?= acActionField($acCsrf) ?>
            <?php $ccRewardFields('rewards',$values,RmdCompetitionRewards::CUP_LABELS+['win'=>'Sieg','draw'=>'Unentschieden','champion'=>'Meisterschaft','promotion'=>'Aufstieg']);
                if (!$national && !$division) {
                    $ccRewardFields('placement',$rules['placement'],[]);
                    $ccRewardFields('rounds',$rules['rounds'],['playoff'=>'Play-offs','r16'=>'Achtelfinale','quarter'=>'Viertelfinale',
                        'semi'=>'Halbfinale','final'=>'Finale','title'=>'Titelgewinn']);
                } ?>
            <button type="submit" class="btn btn-primary" name="save_rewards" value="1">Vorlage speichern</button>
        </form></section>
<?php endif ?>
