<?php
$managerDate=static fn($value)=>(int)$value>0?date('d.m.Y',(int)$value):'—';
$managerDuration=static fn($start,$end=0)=>(int)$start>0 ? max(0,(int)floor((((int)$end?:getNowAsTimestamp())-(int)$start)/86400)).' Tage' : '—';
$managerLink=static fn($id)=>$url('managers',['manager'=>$id]);
$managerClub=static fn($m)=>!empty($m['club_id'])?$nameCell($url('clubs',['club'=>$m['club_id']]),$m['club_name'],'club',$m['club_picture']??''):'Vereinslos';
$managerLeague=static fn($m)=>!empty($m['league_id'])?$leagueLink(['id'=>$m['league_id'],'name'=>$m['league_name'],'logo'=>$m['league_logo']]):'—';
$managerAvatar=static function($m) use ($load,$e): string {
    $avatar=$load('users',$m['picture']??'')?:$load('user',$m['picture']??'');
    return $avatar?'<img class="rfd-manager-avatar" src="'.$e($avatar).'" alt="">':'<span class="rfd-manager-avatar rfd-manager-placeholder" aria-label="Kein Benutzerbild">👤</span>';
};
$managerStats=static function($stats) use ($cards,$n): void {
    $games=$stats['matches'];
    $cards(['Pflichtspiele'=>$n($games),'Siege'=>$n($stats['wins']),'Unentschieden'=>$n($stats['draws']),
        'Niederlagen'=>$n($stats['losses']),'Siegquote'=>$games?$n(100*$stats['wins']/$games,1).' %':'—',
        'Ø Punkte (Dreipunktewert)'=>$games?$n((3*$stats['wins']+$stats['draws'])/$games,2):'—',
        'Tore'=>$n($stats['goals']),'Gegentore'=>$n($stats['conceded']),'Tordifferenz'=>$n($stats['goals']-$stats['conceded'])]);
};
$managerStations=static function($career) use ($managerClub,$managerLeague,$managerDate,$managerDuration,$e,$n,$noData): void {
    if (!$career['stations']) { $noData('Es liegen keine belegten Amtszeiten vor.'); return; }
    echo '<div class="rfd-manager-stations">';
    foreach ($career['stations'] as $station) {
        $current=$career['current'] && $career['current']['id']===$station['id'];
        echo '<div class="rfd-manager-station"><div><strong>'.$managerClub($station).'</strong><small>'.$e($managerDate($station['date_from']).' – '.($current?'Heute':$managerDate($station['date_to']))).' · '.$e($managerDuration($station['date_from'],$station['date_to'])).'</small></div><div>'.$managerLeague($station).'</div><div><strong>'.($station['date_from']?$n($station['stats']['matches']):'—').' Spiele</strong><small>'.($station['date_from']?$n($station['stats']['wins']):'—').' Siege · '.($station['date_from']?$n($station['stats']['titles']):'—').' Titel</small></div>'.($current?'<span class="rfd-manager-current">Im Amt</span>':'').'</div>';
    }
    echo '</div>';
};
$managers=$data['managerList']??[];
$managerId=max(0,(int)$param('manager'));
if (!$managerId):
    $managerPage=max(1,(int)$param('mpage'));
    $managerMore=count($managers)>25;
    $managerFilters=array_filter(['q'=>$query,'manager_nation'=>$param('manager_nation'),'manager_league'=>$param('manager_league'),'manager_club'=>$param('manager_club'),'manager_status'=>$param('manager_status'),'manager_sort'=>$param('manager_sort'),'manager_former'=>$param('manager_former'),'registered_from'=>$param('registered_from'),'registered_to'=>$param('registered_to'),'manager_days'=>$param('manager_days'),'manager_titles'=>$param('manager_titles')]);
?>
<section class="fw-panel"><h3>Manager der Spielwelt</h3>
    <form class="rfd-manager-filters" action="<?= $e($root) ?>" method="get">
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="managers">
        <label>Managername<input type="search" name="q" placeholder="Manager suchen" value="<?= $e($query) ?>" maxlength="100"></label>
        <label>Nation<select name="manager_nation"><option value="">Alle Nationen</option><?php foreach (array_unique(array_column($leagues,'land')) as $land): ?><option <?= $param('manager_nation')===$land?'selected':'' ?>><?= $e($land) ?></option><?php endforeach ?></select></label>
        <label>Liga<select name="manager_league"><option value="">Alle Ligen</option><?php foreach ($leagues as $league): ?><option value="<?= (int)$league['id'] ?>" <?= (int)$param('manager_league')===(int)$league['id']?'selected':'' ?>><?= $e($league['name']) ?></option><?php endforeach ?></select></label>
        <label>Verein<select name="manager_club"><option value="">Alle Vereine</option><?php foreach ($clubs as $club): ?><option value="<?= (int)$club['team_id'] ?>" <?= (int)$param('manager_club')===(int)$club['team_id']?'selected':'' ?>><?= $e($club['team_name']) ?></option><?php endforeach ?></select></label>
        <label>Status<select name="manager_status"><option value="">Alle Manager</option><option value="active" <?= $param('manager_status')==='active'?'selected':'' ?>>Im Amt</option><option value="free" <?= $param('manager_status')==='free'?'selected':'' ?>>Vereinslos</option><option value="former" <?= $param('manager_status')==='former'?'selected':'' ?>>Ehemalige Manager</option></select></label>
        <label>Ehemaliger Verein<select name="manager_former"><option value="">Alle Vereine</option><?php foreach ($clubs as $club): ?><option value="<?= (int)$club['team_id'] ?>" <?= (int)$param('manager_former')===(int)$club['team_id']?'selected':'' ?>><?= $e($club['team_name']) ?></option><?php endforeach ?></select></label>
        <label>Registriert ab<input type="date" name="registered_from" value="<?= $e($param('registered_from')) ?>"></label>
        <label>Registriert bis<input type="date" name="registered_to" value="<?= $e($param('registered_to')) ?>"></label>
        <label>Amtsdauer (Tage, mindestens)<input type="number" min="0" name="manager_days" value="<?= $e($param('manager_days')) ?>"></label>
        <label>Titel (mindestens)<input type="number" min="0" name="manager_titles" value="<?= $e($param('manager_titles')) ?>"></label>
        <label>Sortierung<select name="manager_sort"><?php foreach ([''=>'Managername','registered'=>'Registrierungsdatum','appointed'=>'Amtsbeginn','duration'=>'Amtsdauer','stations'=>'Vereinsstationen','matches'=>'Pflichtspiele','wins'=>'Siege','winrate'=>'Siegquote','titles'=>'Titel'] as $key=>$label): ?><option value="<?= $e($key) ?>" <?= $param('manager_sort')===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach ?></select></label>
        <button type="submit">Filtern</button>
    </form>
    <?php if (!$managers): $noData(); else: ?>
    <div class="fw-scroll"><table class="rfd-manager-table"><thead><tr><?php foreach (['Manager','Aktueller Verein','Liga','Registriert seit','Im Amt seit','Amtsdauer','Stationen','Pflichtspiele','Titel','Historie'] as $label): ?><th scope="col"><?= $e($label) ?></th><?php endforeach ?></tr></thead><tbody>
    <?php foreach (array_slice($managers,0,25) as $manager): $career=$manager['career']; $start=$career['current']['date_from']??0; $stats=$career['totals']; $rowId='rfd-career-'.(int)$manager['id']; ?>
        <tr><td><span class="fw-name"><?= $managerAvatar($manager) ?><?= $a($managerLink($manager['id']),$manager['nick']) ?></span></td><td><?= $managerClub($manager) ?></td><td><?= $managerLeague($manager) ?></td><td><?= $managerDate($manager['datum_anmeldung']) ?></td><td><?= $managerDate($start) ?></td><td><?= $e($managerDuration($start)) ?></td><td><?= count($career['stations']) ?></td><td><?= $n($stats['matches']) ?></td><td><?= $n($stats['titles']) ?></td><td><button class="rfd-career-toggle" type="button" aria-label="Karriere von <?= $e($manager['nick']) ?>" aria-controls="<?= $rowId ?>" aria-expanded="false">⌄</button></td></tr>
        <tr id="<?= $rowId ?>" class="rfd-career-detail" hidden><td colspan="10"><div class="rfd-manager-expanded"><h4><?= $e($manager['nick']) ?> · Managerkarriere</h4><?php $cards(['Vereinsstationen'=>count($career['stations']),'Pflichtspiele'=>$stats['matches'],'Siege'=>$stats['wins'],'Titel'=>$stats['titles']]); $managerStations($career); ?><p class="fw-more"><?= $a($managerLink($manager['id']),'Vollständiges Managerprofil →') ?></p></div></td></tr>
    <?php endforeach ?></tbody></table></div>
    <script>document.querySelectorAll('.rfd-career-toggle').forEach(button=>button.addEventListener('click',()=>{const row=document.getElementById(button.getAttribute('aria-controls'));const opening=row.hidden;row.hidden=!opening;button.setAttribute('aria-expanded',String(opening));button.textContent=opening?'⌃':'⌄';}));</script>
    <nav class="fw-pagination"><?php if ($managerPage>1): ?><?= $a($url('managers',['mpage'=>$managerPage-1]+$managerFilters),'← Zurück') ?><?php endif ?><span>Seite <?= $managerPage ?></span><?php if ($managerMore): ?><?= $a($url('managers',['mpage'=>$managerPage+1]+$managerFilters),'Weiter →') ?><?php endif ?></nav>
    <?php endif ?>
</section>
<?php elseif (!$managers): ?>
<section class="fw-panel"><?php $noData('Dieses Managerprofil ist nicht verfügbar.'); ?></section>
<?php else:
$manager=$managers[0];$career=$manager['career'];$stats=$career['totals'];$current=$career['current'];$start=$current['date_from']??0;
$tabs=['overview'=>'Übersicht','career'=>'Karriere','performance'=>'Leistungsdaten','transfers'=>'Transfers','titles'=>'Titel & Erfolge','awards'=>'Auszeichnungen','records'=>'Rekorde','media'=>'Medien'];
$tab=$param('profile');if (!isset($tabs[$tab])) $tab='overview';
?>
<section class="fw-panel rfd-player-header"><div class="rfd-player-identity"><div class="rfd-manager-large-avatar"><?= $managerAvatar($manager) ?></div><div class="rfd-player-name"><h2><?= $e($manager['nick']) ?></h2><p><?= $managerClub($manager) ?> · <?= $managerLeague($manager) ?></p><p>Mitglied seit <?= $managerDate($manager['datum_anmeldung']) ?> · Im Amt seit <?= $managerDate($start) ?> · <?= $e($managerDuration($start)) ?></p><p><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'managers']),'Zum RFI-Managerindex →') ?></p></div><dl class="rfd-player-metrics"><div><dt>Vereinsstationen</dt><dd><?= count($career['stations']) ?></dd></div><div><dt>Titel</dt><dd><?= $stats['titles'] ?></dd></div></dl></div>
<nav class="rfd-profile-tabs" aria-label="Managerprofil"><?php foreach ($tabs as $key=>$label): ?><a href="<?= $e($url('managers',['manager'=>$managerId,'profile'=>$key])) ?>" <?= $tab===$key?'aria-current="page"':'' ?>><?= $e($label) ?></a><?php endforeach ?></nav></section>
<?php if ($tab==='overview' || $tab==='performance'): ?>
<section class="fw-panel"><h3>Karrierebilanz</h3><?php $managerStats($stats); ?><?php if ($stats['matches']): ?><div class="rfd-manager-balance" aria-label="Siege, Unentschieden und Niederlagen"><?php foreach (['wins','draws','losses'] as $result): ?><span class="<?= $result ?>" style="width:<?= 100*$stats[$result]/$stats['matches'] ?>%"></span><?php endforeach ?></div><p class="fw-note"><?= $stats['wins'] ?> Siege · <?= $stats['draws'] ?> Remis · <?= $stats['losses'] ?> Niederlagen</p><?php endif ?></section>
<?php if ($tab==='overview'): ?><div class="rfd-player-grid"><section class="fw-panel"><h3>Aktuelle Vereinsstation</h3><?php if (!empty($current['date_from'])) $managerStats($current['stats']); else $noData('Kein belegter Amtsbeginn vorhanden.'); ?></section><section class="fw-panel"><h3>Letzte Vereinsstationen</h3><?php $managerStations($career); ?></section></div><?php endif ?>
<section class="fw-panel"><h3><?= $tab==='overview'?'Letzte Pflichtspiele':'Pflichtspiele' ?></h3><?php $rows=[];foreach (array_slice($career['matches'],0,$tab==='overview'?5:100) as $match) $rows[]=[$managerDate($match['datum']),$competitionLabel($match['pokalname']?:($leagues[$match['liga_id']]['name']??$match['spieltyp'])),$nameCell($url('clubs',['club'=>$match['home_verein']]),$match['home_name'],'club',$match['home_picture']),$nameCell($url('clubs',['club'=>$match['gast_verein']]),$match['away_name'],'club',$match['away_picture']),$n($match['home_tore']).':'.$n($match['gast_tore'])];$table(['Datum','Wettbewerb','Heim','Gast','Ergebnis'],$rows); ?></section>
<?php elseif ($tab==='career'): ?><section class="fw-panel"><h3>Vereinsstationen</h3><?php $managerStations($career); ?></section>
<?php elseif ($tab==='titles'): ?><section class="fw-panel"><h3>Titel & Erfolge</h3><?php $rows=[];foreach ($career['titles'] as $title) $rows[]=[$managerDate($title['date_recorded']),$nameCell($url('clubs',['club'=>$title['team_id']]),$title['club_name'],'club',$title['club_picture']),$competitionLabel($title['competition']??'—')];$table(['Datum','Verein','Wettbewerb'],$rows); ?></section>
<?php elseif ($tab==='records'): ?><section class="fw-panel"><h3>Karriererekorde</h3><?php $best=null;$worst=null;foreach ($career['matches'] as $m) {$diff=$m['goals']-$m['conceded'];if ($diff>0&&($best===null||$diff>$best['goals']-$best['conceded'])) $best=$m;if ($diff<0&&($worst===null||$diff<$worst['goals']-$worst['conceded'])) $worst=$m;} $cards(['Höchster Sieg'=>$best?$best['goals'].':'.$best['conceded']:'—','Höchste Niederlage'=>$worst?$worst['goals'].':'.$worst['conceded']:'—','Gewonnene Titel'=>$stats['titles']]); ?></section>
<?php elseif ($tab==='transfers'): ?><section class="fw-panel"><h3>Verantwortete Transfers</h3><?php $rows=[];foreach ($career['transfers']??[] as $t) $rows[]=[$managerDate($t['datum']),$nameCell($url('players',['player'=>$t['spieler_id']]),$t['player_name'],'player',$t['picture']),$e($t['position_main']),$nameCell($url('clubs',['club'=>$t['from_id']]),$t['from_name'],'club',$t['from_logo']),$nameCell($url('clubs',['club'=>$t['to_id']]),$t['to_name'],'club',$t['to_logo']),$t['loan']?'Leihe':'Transfer',...($public?[]:[$money($t['amount'])])];$table(['Datum','Spieler','Position','Von','Zu','Art',...($public?[]:['Ablöse / Leihgebühr'])],$rows); ?></section>
<?php elseif ($tab==='awards'): ?><section class="fw-panel"><h3>Persönliche Auszeichnungen</h3><?php $rows=[];foreach ($career['awards']??[] as $award) $rows[]=[$managerDate($award['created_at']),$e($award['season']),$managerClub($award),$managerLeague($award),$e(['most_active'=>'Aktivster Manager','champion'=>'Meistertrainer','best_win_rate'=>'Beste Siegquote'][$award['award_key']]??$award['award_key'])];$table(['Datum','Saison','Verein','Wettbewerb','Auszeichnung'],$rows); ?></section>
<?php elseif ($tab==='media'): ?><section class="fw-panel"><h3>Royal Media</h3><?php $rows=[];foreach ($career['media']??[] as $article) $rows[]=[$managerDate($article['published_at']),$a($internal('media-center',['article'=>$article['id']]),$article['title'])];$table(['Datum','Artikel'],$rows); ?></section>
<?php else: ?><section class="fw-panel"><h3><?= $e($tabs[$tab]) ?></h3><?php $noData('Für diesen Bereich stehen derzeit keine eindeutig zugeordneten Daten zur Verfügung.'); ?></section><?php endif ?>
<?php endif ?>
