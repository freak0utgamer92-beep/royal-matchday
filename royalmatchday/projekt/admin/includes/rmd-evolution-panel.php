<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
?>
<section class="rt-panel">
<h2>PlayerEvolution</h2>
<?php if (!PlayerEvolutionCycleService::ready($db)): ?>
    <p>Die integrierte Migration für die Entwicklungszyklen steht aus.</p>
<?php else:
    $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
    $history=$q("SELECT E.cycle_id,E.phase,E.status,E.completed_at,C.name FROM rmd_evolution_event E
        JOIN season_cycle C ON C.id=E.cycle_id ORDER BY E.real_at DESC,E.phase LIMIT 36");
    $active=PlayerEvolutionCycleService::active($db);
    $cycle=max(0,(int)($_GET['cycle']??($active[0]['id']??($history[0]['cycle_id']??0))));
    $settings=PlayerEvolutionCycleService::settings($db);
    $activation=PlayerEvolutionCycleService::activation($db);
    $policyLabels=['learning'=>'Altersabhängiger Lernzuwachs','practice'=>'Spielpraxis',
        'performance'=>'Leistung','opponent'=>'Gegnerqualität','aging'=>'Altersabbau',
        'injury'=>'Längere Verletzungen','breakthrough'=>'Außergewöhnliche Entwicklung','friendly'=>'Freundschaftsspiele'];
    $phase=($_GET['phase']??null)==='final'?'final':'winter';
    if (!isset($_GET['phase']) && (PlayerEvolutionCycleService::event($db,$cycle,'winter')['status']??null)==='done') $phase='final';
    $cycleName=$q('SELECT name,status FROM season_cycle WHERE id=?',[$cycle])[0]??null;
    $event=PlayerEvolutionCycleService::event($db,$cycle,$phase);
    $simulating=($_GET['simulate']??null)==='1';
    $frozen=$event && !$simulating;
    $real=time();
    $model=$event??['cycle_id'=>$cycle,'cycle_name'=>$cycleName['name']??'','phase'=>$phase,
        'cutoff'=>(int)getNowAsTimestamp(),'real_at'=>$real,
        'settings'=>json_encode($settings['limits']+['activation'=>$activation??[]],JSON_THROW_ON_ERROR)];
    $p=max(1,min(100000,(int)($_GET['page']??1)));
    $size=40;
    $offset=($p-1)*$size;
    $club=max(0,(int)($_GET['club']??0));
    $league=max(0,(int)($_GET['league']??0));
    $nation=is_string($_GET['nation']??null)?mb_substr(trim($_GET['nation']),0,32):'';
    $minStrength=max(0,min(100,(float)($_GET['min_strength']??0)));
    $maxStrength=max($minStrength,min(100,(float)($_GET['max_strength']??100)));
    $minPotential=max(0,min(100,(float)($_GET['min_potential']??0)));
    $maxPotential=max($minPotential,min(100,(float)($_GET['max_potential']??100)));
    $minAge=max(0,min(100,(int)($_GET['min_age']??0)));
    $maxAge=max($minAge,min(100,(int)($_GET['max_age']??100)));
    $positions=['T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS'];
    $position=in_array($_GET['position']??null,$positions,true)?$_GET['position']:'';
    $squads=['pro'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'];
    $squad=is_string($_GET['squad']??null) && isset($squads[$_GET['squad']])?$_GET['squad']:'';
    $outcomes=['positive'=>'Positiv','neutral'=>'Gleichbleibend','negative'=>'Negativ','talent'=>'Talentdurchbruch','warning'=>'Auffällig'];
    $outcome=is_string($_GET['outlook']??null) && isset($outcomes[$_GET['outlook']])?$_GET['outlook']:'';
    $clubs=$q('SELECT id,name FROM verein WHERE status=1 AND COALESCE(is_reserve,0)=0 ORDER BY name');
    $leagues=$q('SELECT id,name FROM liga ORDER BY name');
    $nations=$q("SELECT DISTINCT land FROM liga WHERE COALESCE(land,'')<>'' ORDER BY land");
    $rows=[];
    $counts=null;
    if ($frozen) {
        $base='FROM rmd_evolution_item I LEFT JOIN verein V ON V.id=I.club_id LEFT JOIN liga L ON L.id=V.liga_id WHERE I.cycle_id=? AND I.phase=?';
        $args=[$cycle,$phase];
        foreach (['I.club_id'=>$club,'V.liga_id'=>$league,'L.land'=>$nation,'I.position_code'=>$position,'I.squad'=>$squad] as $column=>$value) {
            if ($value) { $base.=" AND $column=?"; $args[]=$value; }
        }
        if ($minAge || $maxAge<100) { $base.=' AND I.age BETWEEN ? AND ?'; array_push($args,$minAge,$maxAge); }
        foreach (['strength'=>[$minStrength,$maxStrength],'potential_before'=>[$minPotential,$maxPotential]] as $key=>[$minimum,$maximum]) {
            if ($minimum>0 || $maximum<100) {
                $base.=" AND CAST(JSON_UNQUOTE(JSON_EXTRACT(I.forecast,'$.$key')) AS DECIMAL(7,4)) BETWEEN ? AND ?";
                array_push($args,$minimum,$maximum);
            }
        }
        $counts=$q("SELECT SUM(I.forecast IS NOT NULL AND COALESCE(JSON_EXTRACT(I.forecast,'$.unavailable'),FALSE)=FALSE AND I.delta>0) positive,
            SUM(I.forecast IS NOT NULL AND COALESCE(JSON_EXTRACT(I.forecast,'$.unavailable'),FALSE)=FALSE AND I.delta=0) neutral,
            SUM(I.forecast IS NOT NULL AND COALESCE(JSON_EXTRACT(I.forecast,'$.unavailable'),FALSE)=FALSE AND I.delta<0) negative,
            SUM(I.breakthrough) talent,
            SUM(JSON_EXTRACT(I.forecast,'$.warning')=CAST('true' AS JSON)) warning,
            COUNT(*) total,COUNT(I.forecast) previewed $base",$args)[0];
        $condition=match($outcome) {
            'positive'=>'I.delta>0','neutral'=>"I.forecast IS NOT NULL AND I.delta=0 AND COALESCE(JSON_EXTRACT(I.forecast,'$.unavailable'),FALSE)=FALSE",
            'negative'=>'I.delta<0','talent'=>'I.breakthrough=1','warning'=>"JSON_EXTRACT(I.forecast,'$.warning')=CAST('true' AS JSON)",
            default=>'1=1',
        };
        $rows=$q("SELECT I.*,V.name club_name $base AND $condition
            ORDER BY I.scope,I.player_id LIMIT ".($size+1)." OFFSET $offset",$args);
    } elseif ($cycleName && $cycleName['status']==='active' && (!$event || $event['status']!=='done')) {
        $leagueWhere=$league?" AND P.evolution_league=$league":'';
        $clubWhere=$club?" AND P.evolution_club=$club":'';
        $queryArgs=[];
        $sources=[];
        foreach (['senior','youth'] as $scope) {
            if (($scope==='youth' && $squad && $squad!=='youth') || ($scope==='senior' && $squad==='youth')) continue;
            $roster=PlayerEvolutionCycleService::roster($cycle,$scope);
            $sql="SELECT '$scope' scope,P.id,P.evolution_name FROM ($roster) P LEFT JOIN liga L ON L.id=P.evolution_league WHERE 1=1$clubWhere$leagueWhere";
            foreach (['P.position_main'=>$position,'P.evolution_squad'=>$squad,'L.land'=>$nation] as $column=>$value) {
                if ($value) { $sql.=" AND $column=?"; $queryArgs[]=$value; }
            }
            $strengthColumn=$scope==='youth'?'P.strength':'P.w_staerke';
            foreach ([$strengthColumn=>[$minStrength,$maxStrength],'P.potenzial'=>[$minPotential,$maxPotential]] as $column=>[$minimum,$maximum]) {
                if ($minimum>0 || $maximum<100) {
                    $sql.=" AND $column BETWEEN ? AND ?";
                    array_push($queryArgs,$minimum,$maximum);
                }
            }
            if ($minAge || $maxAge<100) {
                $fallback=$scope==='youth'?'P.age':'0';
                $sql.=" AND COALESCE(TIMESTAMPDIFF(YEAR,NULLIF(P.geburtstag,'0000-00-00'),?),$fallback) BETWEEN ? AND ?";
                array_push($queryArgs,date('Y-m-d',$model['real_at']),$minAge,$maxAge);
            }
            $sources[]=$sql;
        }
        $ids=$q(implode(' UNION ALL ',$sources)." ORDER BY scope,id LIMIT ".($size+1)." OFFSET $offset",$queryArgs);
        foreach (array_slice($ids,0,$size) as $identity) {
            $roster=PlayerEvolutionCycleService::roster($cycle,$identity['scope']);
            $player=$q("SELECT P.* FROM ($roster) P WHERE P.id=?",[(int)$identity['id']])[0]??null;
            if (!$player) continue;
            $forecast=PlayerEvolutionCycleService::forecast($player,$model);
            $rows[]=['player_name'=>$player['evolution_name'],'position_code'=>$player['position_main'],'squad'=>$player['evolution_squad'],
                'club_name'=>$player['evolution_club_name'],'forecast'=>json_encode($forecast,JSON_THROW_ON_ERROR),'outcome'=>null];
        }
    }
    $next=(isset($ids)?count($ids):count($rows))>$size;
    $link=static fn($changes=[])=>'?'.http_build_query(array_replace(['site'=>'rmd-technology','tab'=>'playerevolution',
        'cycle'=>$cycle,'phase'=>$phase,'club'=>$club,'league'=>$league,'position'=>$position,'min_age'=>$minAge,'max_age'=>$maxAge,
        'squad'=>$squad,'outlook'=>$outcome,'simulate'=>(int)$simulating,'nation'=>$nation,
        'min_strength'=>$minStrength,'max_strength'=>$maxStrength,'min_potential'=>$minPotential,'max_potential'=>$maxPotential],$changes));
    $stage=['preview'=>'Vorschau wird aufgebaut','ready'=>'Vorschau vollständig','applying'=>'Übernahme läuft',
        'sealing'=>'Vorschau festschreiben','restoring'=>'Wiederherstellung','checking'=>'Abschlussprüfung','economy'=>'Marktwerte werden verarbeitet','notify'=>'Kaderberichte werden verschickt','done'=>'Abgeschlossen'];
    ?>
    <?php if ($feedback): ?><p role="status"><?= $esc($feedback) ?></p><?php endif ?>
    <?php if ($activation===null): ?>
        <p><a href="?site=database-migrations#rmd-migrations">Migration 202612110009 für Dezimalentwicklung und Entwicklungsstart anwenden</a></p>
    <?php elseif (!$activation): ?>
        <form method="post">
            <?= acActionField($acCsrf) ?>
            <p><label><input type="checkbox" name="confirm_career_start" value="1" required>
                Reguläre Entwicklung ab jetzt starten. Bestehende Basiswerte und gebuchte Fortschritte werden übernommen.</label></p>
            <button type="submit" class="btn btn-primary" name="rmd_activate_evolution" value="1">Entwicklungsstart freigeben</button>
        </form>
    <?php else: ?>
        <p>Reguläre Entwicklung aktiv seit <?= $esc(date('d.m.Y H:i',(int)$activation['activated_at'])) ?>.</p>
    <?php endif ?>
    <?php require __DIR__.'/rmd-evolution-monitor.php'; ?>
    <?php if ($activation): ?>
    <details<?= isset($_POST['rmd_reverse_development_match'])?' open':'' ?>>
        <summary>Entwicklungsbuchung eines Spiels korrigieren</summary>
        <p>Hier lässt sich die letzte unveröffentlichte Buchung eines Spielers zurücknehmen. Anschließend kann die reguläre Neusimulation seinen Fortschritt erneut erfassen.</p>
        <form method="post">
            <?= acActionField($acCsrf) ?>
            <label>Spiel-ID <input type="number" name="development_match" min="1" required></label>
            <label>Spieler-ID <input type="number" name="development_player" min="1" required></label>
            <label>Bereich <select name="player_scope"><option value="senior">Profis und Reserve</option><option value="youth">Jugend</option></select></label>
            <label>Grund <input name="development_reason" minlength="5" maxlength="500" required></label>
            <label><input type="checkbox" name="confirm_development_reversal" value="1" required> Rücknahme bestätigen</label>
            <button type="submit" name="rmd_reverse_development_match" value="1">Entwicklungsbuchung zurücknehmen</button>
        </form>
    </details>
    <?php endif ?>
    <p><?= $esc($cycleName['name']??'Kein aktiver Saisonzyklus') ?> · <?= $esc(PlayerEvolutionCycleService::PHASES[$phase]) ?>
        <?php if ($event): ?> · <?= $esc($stage[$event['status']]) ?><?php endif ?></p>
    <?php if (!empty($event['last_error'])): ?><p role="status"><?= $esc($event['last_error']) ?></p><?php endif ?>
    <p><?php if ($frozen): ?>Gespeicherte Vorschau zum Stichtag <?= $esc(date('d.m.Y H:i',(int)$event['real_at'])) ?>.
        <?php else: ?>Simulation aus dem bisher erfassten Fortschritt. Die Berechnung speichert keine Spielerdaten.<?php endif ?>
        <?php if ($event && $event['status']!=='done'): ?>
            <a href="<?= $esc($link(['simulate'=>$frozen?1:0])) ?>"><?= $frozen?'Aktuellen Zustand simulieren':'Gespeicherte Vorschau' ?></a>
        <?php endif ?></p>
    <form method="get">
        <input type="hidden" name="site" value="rmd-technology"><input type="hidden" name="tab" value="playerevolution">
        <input type="hidden" name="simulate" value="<?= (int)$simulating ?>">
        <label>Saison-ID <input type="number" name="cycle" min="1" value="<?= $cycle ?>"></label>
        <label>Update <select name="phase"><?php foreach (PlayerEvolutionCycleService::PHASES as $key=>$label): ?>
            <option value="<?= $esc($key) ?>"<?= $key===$phase?' selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label>
        <label>Verein <select name="club"><option value="">Alle</option><?php foreach ($clubs as $choice): ?>
            <option value="<?= (int)$choice['id'] ?>"<?= (int)$choice['id']===$club?' selected':'' ?>><?= $esc($choice['name']) ?></option><?php endforeach ?></select></label>
        <label>Liga <select name="league"><option value="">Alle</option><?php foreach ($leagues as $choice): ?>
            <option value="<?= (int)$choice['id'] ?>"<?= (int)$choice['id']===$league?' selected':'' ?>><?= $esc($choice['name']) ?></option><?php endforeach ?></select></label>
        <label>Nation <select name="nation"><option value="">Alle</option><?php foreach ($nations as $choice): ?>
            <option value="<?= $esc($choice['land']) ?>"<?= $choice['land']===$nation?' selected':'' ?>><?= $esc($choice['land']) ?></option><?php endforeach ?></select></label>
        <label>Position <select name="position"><option value="">Alle</option><?php foreach ($positions as $code): ?>
            <option<?= $code===$position?' selected':'' ?>><?= $esc($code) ?></option><?php endforeach ?></select></label>
        <label>Alter ab <input type="number" name="min_age" min="0" max="100" value="<?= $minAge ?>"></label>
        <label>Alter bis <input type="number" name="max_age" min="0" max="100" value="<?= $maxAge ?>"></label>
        <?php foreach (['min_strength'=>['Stärke ab',$minStrength],'max_strength'=>['Stärke bis',$maxStrength],
            'min_potential'=>['Potenzial ab',$minPotential],'max_potential'=>['Potenzial bis',$maxPotential]] as $key=>[$title,$value]): ?>
            <label><?= $esc($title) ?> <input name="<?= $key ?>" type="number" min="0" max="100" step="0.1" value="<?= $value ?>"></label>
        <?php endforeach; ?>
        <label>Mannschaft <select name="squad"><option value="">Alle</option><?php foreach ($squads as $code=>$label): ?>
            <option value="<?= $esc($code) ?>"<?= $code===$squad?' selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label>
        <?php if ($frozen): ?><label>Entwicklung <select name="outlook"><option value="">Alle</option><?php foreach ($outcomes as $code=>$label): ?>
            <option value="<?= $esc($code) ?>"<?= $code===$outcome?' selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label><?php endif ?>
        <button type="submit">Filtern</button>
    </form>
    <?php if ($counts): ?>
        <p>Vorschau <?= (int)$counts['previewed'] ?> / <?= (int)$counts['total'] ?>.
        <?php foreach ($outcomes as $code=>$label): ?><a href="<?= $esc($link(['outlook'=>$code])) ?>"><?= $esc($label) ?> (<?= (int)$counts[$code] ?>)</a> <?php endforeach ?></p>
    <?php endif ?>
    <div style="overflow:auto">
    <table class="table table-striped">
        <thead><tr><th>Spieler</th><th>Verein</th><th>Position / Bereich</th><th>Vor Update</th><th>Prognose</th><th>Übernommen</th><th>Entwicklung</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($rows,0,$size) as $row):
            $prediction=json_decode($row['forecast']??'null',true);
            $actual=json_decode($row['outcome']??'null',true);
            $budget=$prediction['budget']??[];
            ?>
            <tr>
                <td><?= $esc($row['player_name']) ?><?= isset($prediction['age'])?' · '.(int)$prediction['age']:'' ?></td>
                <td><?= $esc($row['club_name']) ?></td>
                <td><?= $esc($row['position_code'].' / '.$squads[$row['squad']]) ?></td>
                <td><?= $esc(PlayerRatingService::format($prediction['strength']??null)) ?></td>
                <td><?= isset($prediction['strength'])?$esc(PlayerRatingService::format($prediction['strength']+$prediction['delta']).' ('.PlayerRatingService::formatChange(PlayerRatingService::visibleChange($prediction['strength'],$prediction['strength']+$prediction['delta'])).')'):'–' ?></td>
                <td><?= isset($actual['after']['strength'])?$esc(PlayerRatingService::format($actual['after']['strength']).' ('.PlayerRatingService::formatChange(PlayerRatingService::visibleChange($actual['before']['strength'],$actual['after']['strength'])).')'):'–' ?></td>
                <td><?php if (isset($prediction['strength'])): ?>
                    <details><summary>Attributveränderungen und Faktoren</summary>
                    <p><?= $esc(GamePlayerDevelopmentService::LIMIT_TYPES[$budget['type']??'']??'') ?>
                        <?php if (!empty($budget['profile_warning'])): ?> · Attributbasis prüfen<?php endif ?>
                        <?php if (abs($prediction['delta'])>=2): ?> · Stärkebewegung von mindestens zwei Punkten<?php endif ?></p>
                    <p>Leistungswert <?= $esc($prediction['performance']??'–') ?> · Potenzialspielraum <?= $esc(PlayerRatingService::format($prediction['potential_room']??null)) ?> ·
                        Wochen mit Verletzung <?= (int)$prediction['injured_weeks'] ?>.
                        <?php if (isset($prediction['potential_before'],$prediction['potential_after']) && $prediction['potential_before']!==$prediction['potential_after']): ?>
                            Potenzial <?= $esc(PlayerRatingService::format($prediction['potential_before'])) ?> → <?= $esc(PlayerRatingService::format($prediction['potential_after'])) ?>.
                        <?php endif ?>
                        Alterseinfluss <?= ($prediction['age_effect']??0)>0?'fördernd':(($prediction['age_effect']??0)<0?'dämpfend':'ausgeglichen') ?>.</p>
                    <p><?php foreach ($squads as $code=>$label): ?><?= $esc($label) ?> <?= (int)($prediction['minutes'][$code]??0) ?> Min. <?php endforeach ?></p>
                    <?php if (!empty($prediction['internal_progress'])): ?>
                        <p>Interner Restfortschritt nach der Prognose</p>
                        <ul><?php foreach ($prediction['internal_progress'] as $name=>$value): if (!$value) continue; ?>
                            <li><?= $esc(PlayerGlobalAttributeService::getAttributeLabelDe(substr($name,3))) ?> <?= $esc(number_format((float)$value,4,',','.')) ?></li>
                        <?php endforeach; ?></ul>
                    <?php endif; ?>
                    <?php if (isset($budget['strength'][1],$budget['strength'][-1])): ?>
                        <p>Stärkespielraum beim Update +<?= $esc(PlayerRatingService::format($budget['strength'][1]['available'])) ?> / −<?= $esc(PlayerRatingService::format($budget['strength'][-1]['available'])) ?>.
                        Letzte zwölf Monate +<?= $esc(PlayerRatingService::format($budget['strength'][1]['used_12m'])) ?> / −<?= $esc(PlayerRatingService::format($budget['strength'][-1]['used_12m'])) ?>.</p>
                    <?php endif ?>
                    <?php if ($prediction['attributes']): ?><ul><?php foreach ($prediction['attributes'] as $key=>[$before,$after]): ?>
                        <?php $side=$budget['attributes'][$key][$after<=>$before]??null ?>
                        <li><?= $esc(PlayerGlobalAttributeService::getAttributeLabelDe(substr($key,3))) ?> <?= (int)$before ?> → <?= (int)$after ?>
                            <?php if ($side): ?> · Spielraum <?= (int)$side['available'] ?> · in zwölf Monaten verbraucht <?= (int)$side['used_12m'] ?><?php endif ?></li><?php endforeach ?></ul>
                    <?php else: ?><p>Keine Attributänderung in der Vorschau.</p><?php endif ?>
                    </details>
                <?php elseif (!empty($prediction['unavailable'])): ?>Spielerprofil nicht verfügbar<?php else: ?>Ausstehend<?php endif ?></td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?><tr><td colspan="7">Keine Spieler für diese Auswahl.</td></tr><?php endif ?>
        </tbody>
    </table>
    </div>
    <?php if ($p>1): ?><a href="<?= $esc($link(['page'=>$p-1])) ?>">Vorherige Seite</a><?php endif ?>
    <?php if ($next): ?><a href="<?= $esc($link(['page'=>$p+1])) ?>">Nächste Seite</a><?php endif ?>
    <h3>Update-Historie</h3>
    <ul><?php foreach ($history as $entry): ?>
        <li><a href="<?= $esc($link(['cycle'=>$entry['cycle_id'],'phase'=>$entry['phase'],'simulate'=>0])) ?>"><?= $esc($entry['name'].' · '.PlayerEvolutionCycleService::PHASES[$entry['phase']]) ?></a>
            · <?= $esc($entry['completed_at']?date('d.m.Y H:i',(int)$entry['completed_at']):$stage[$entry['status']]) ?></li>
    <?php endforeach ?></ul>
    <details><summary>Entwicklungsgrenzen konfigurieren</summary>
        <p>Revision <?= (int)$settings['revision'] ?>. Neue Faktoren gelten für künftige Ereignisse. Bereits versiegelte Updates behalten ihre Fassung.</p>
        <form method="post">
            <?= acActionField($acCsrf) ?>
            <input type="hidden" name="revision" value="<?= (int)$settings['revision'] ?>">
            <?php $policy=($settings['limits']['policy']??[])+GamePlayerDevelopmentService::defaultPolicy(); ?>
            <fieldset><legend>Entwicklungsfaktoren</legend>
            <?php foreach ($policyLabels as $key=>$label): ?>
                <label><?= $esc($label) ?> <input type="number" step="0.01" min="0" max="<?= $key==='friendly'?'0.20':'2' ?>"
                    name="development_policy[<?= $esc($key) ?>]" value="<?= $esc($policy[$key]) ?>" required></label>
            <?php endforeach; ?>
            </fieldset>
            <?php foreach (GamePlayerDevelopmentService::LIMIT_TYPES as $code=>$type): $groups=$settings['limits'][$code]; ?>
                <fieldset><legend><?= $esc(GamePlayerDevelopmentService::LIMIT_TYPES[$code]) ?></legend>
                    <?php foreach ($groups as $metric=>$values): ?>
                        <p><strong><?= $metric==='strength'?'Gesamtstärke':'Je Attribut' ?></strong>
                        <?php foreach (['Update +','Update −','Saison +','Saison −','12 Monate +','12 Monate −'] as $index=>$label): ?>
                            <label><?= $esc($label) ?> <input type="number" min="0" max="30" required
                                name="limits[<?= $esc($code) ?>][<?= $esc($metric) ?>][<?= $index ?>]" value="<?= (int)$values[$index] ?>"></label>
                        <?php endforeach ?></p>
                    <?php endforeach ?>
                </fieldset>
            <?php endforeach ?>
            <button type="submit" name="rmd_save_evolution_limits" value="1">Entwicklungsgrenzen speichern</button>
        </form>
    </details>
<?php endif ?>
</section>
