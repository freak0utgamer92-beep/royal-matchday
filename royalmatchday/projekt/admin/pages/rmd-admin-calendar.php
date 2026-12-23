<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdCommunityAwards.class.php';
require_once BASE_FOLDER.'/classes/services/RmdTeamCenter.class.php';
require_once BASE_FOLDER.'/classes/services/RmdAdminNotes.class.php';
$query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
$month = $_GET['month'] ?? '';
$date = is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)
    ? new DateTimeImmutable($month.'-01',new DateTimeZone('Europe/Berlin'))
    : new DateTimeImmutable('first day of this month',new DateTimeZone('Europe/Berlin'));
$start = $date->setTime(0,0);
$end = $start->modify('+1 month');
$when = [$start->getTimestamp(),$end->getTimestamp()];
$base = 'index.php?site=rmd-admin-calendar&month=';
$groups = [];
$categoryFilter=is_string($_GET['type']??null)?$_GET['type']:'';
$countryFilter=is_string($_GET['nation']??null)?$_GET['nation']:'';
$competitionFilter=is_string($_GET['competition']??null)?$_GET['competition']:'';
$categories=['Profiliga'=>'#a72334','Hintergrund'=>'#162947','Jugend'=>'#12623c','Nationaler Pokal'=>'#a94b06',
    'International'=>'#1954a3','Auslosung'=>'#6d368e','Awards'=>'#6d368e'];
$nations=[]; $competitions=[];
$add = static function(int $time,string $label,string $url,string $category,string $nation='',string $competition='') use
    (&$groups,&$nations,&$competitions,$when,$categoryFilter,$countryFilter,$competitionFilter) {
    if ($time >= $when[0] && $time < $when[1]) {
        if ($nation!=='') $nations[$nation]=true;
        if ($competition!=='') $competitions[$competition]=true;
        if (($categoryFilter && $categoryFilter!==$category) || ($countryFilter && $countryFilter!==$nation)
            || ($competitionFilter && $competitionFilter!==$competition)) return;
        $groups[RmdCompetitionTimes::day($time)->format('Y-m-d')][] = ['time'=>$time,'label'=>$label,'url'=>$url,'category'=>$category];
    }
};
foreach ($query("SELECT M.datum,M.spieltyp,M.pokalname,M.pokalrunde,L.land,L.name,L.visibility_mode,COUNT(*) AS total
    FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),S.liga_id)
    WHERE M.datum>=? AND M.datum<? GROUP BY M.datum,M.spieltyp,M.pokalname,M.pokalrunde,L.land,L.name,L.visibility_mode",$when) as $match) {
    $cup=(string)$match['pokalname'];
    $league=$match['spieltyp']==='Ligaspiel';
    $international=$cup!=='' && InternationalCompetitionService::competitionCodeFromCupName($cup)!=='';
    $category=$league?($match['visibility_mode']==='background'?'Hintergrund':'Profiliga')
        :($international?'International':($cup!==''?'Nationaler Pokal':'Spielbetrieb'));
    $competition=$cup?:($match['name']??$match['spieltyp']);
    $add((int)$match['datum'],$competition.' · '.$match['total'].' Spiele'.($match['pokalrunde']?' · '.$match['pokalrunde']:''),
        'index.php?site=manage&entity=match',$category,$international?'':($match['land']??''),$competition);
}
if ($query("SHOW TABLES LIKE 'youth_league'")) {
    foreach ($query("SELECT M.matchdate,Y.name,Y.land,COUNT(*) AS total FROM youthmatch M
        LEFT JOIN youth_league Y ON Y.id=M.youth_league_id WHERE M.matchdate>=? AND M.matchdate<?
        GROUP BY M.matchdate,Y.name,Y.land",$when) as $match) {
        $name=$match['name']??'Youth League / Jugendspiele';
        $add((int)$match['matchdate'],$name.' · '.$match['total'].' Spiele','?site=youth-league-generator','Jugend',$match['land']??'',$name);
    }
}
if (FmtvService::ready($db)) {
    foreach ($query("SELECT competition,round_name,scheduled_at FROM fmtv_show WHERE scheduled_at>=? AND scheduled_at<?
        AND mode='official' AND status<>'cancelled'",$when) as $draw) {
        $add((int)$draw['scheduled_at'],$draw['competition'].' · '.$draw['round_name'],'?site=fmtv','Auslosung','',$draw['competition']);
    }
}
foreach ($query('SELECT id,name,start_date,planned_end_date FROM season_cycle WHERE
    (start_date>=? AND start_date<?) OR (planned_end_date>=? AND planned_end_date<?)',array_merge($when,$when)) as $cycle) {
    $add((int)$cycle['start_date'],$cycle['name'].' · Saisonstart','index.php?site=season-scheduler','Saison');
    $add((int)$cycle['planned_end_date'],$cycle['name'].' · Geplantes Ende','index.php?site=season-scheduler','Saison');
}
if (RmdCommunityAwards::ready($db)) {
    foreach ($query('SELECT id,title,starts_at,ends_at,publish_at,released FROM rmd_award_ballot WHERE
        (starts_at>=? AND starts_at<?) OR (ends_at>=? AND ends_at<?) OR (publish_at>=? AND publish_at<?)',
        array_merge($when,$when,$when)) as $award) {
        foreach (['starts_at'=>'Abstimmungsbeginn','ends_at'=>'Abstimmungsende','publish_at'=>'Ergebnis'] as $field=>$label) {
            $add((int)$award[$field],$award['title'].' · '.$label.($award['released']?'':' (Entwurf)'),
                'index.php?site=rmd-community-awards&id='.$award['id'],'Awards');
        }
    }
}
require_once BASE_FOLDER.'/classes/services/RmdAwardCeremony.class.php';
if (RmdAwardCeremony::ready($db)) {
    foreach ($query('SELECT title,scheduled_at FROM rmd_ceremony WHERE scheduled_at>=? AND scheduled_at<?',$when) as $ceremony) {
        $add((int)$ceremony['scheduled_at'],$ceremony['title'],'index.php?site=rmd-community-awards','Awards');
    }
}
if (RmdTeamCenter::ready($db)) {
    foreach ($query('SELECT T.title,T.due_at,U.nick,U.id FROM rmd_team_task T JOIN rmd_team_assignment A ON A.id=T.assignment_id
        JOIN user U ON U.id=A.user_id WHERE T.completed_at=0 AND A.revoked_at=0 AND T.due_at>=? AND T.due_at<?',$when) as $task) {
        $add((int)$task['due_at'],$task['title'].' · '.$task['nick'],'index.php?site=rmd-team-roles&user_id='.$task['id'],'Aufgaben');
    }
}
if (RmdAdminNotes::ready($db)) {
    foreach ($query('SELECT id,target_type,target_id,title,follow_up_at FROM rmd_admin_note
        WHERE archived=0 AND follow_up_at>=? AND follow_up_at<?',$when) as $note) {
        $add((int)$note['follow_up_at'],$note['title'],RmdAdminNotes::link($note['target_type'],(int)$note['target_id']).'#note-'.$note['id'],'Wiedervorlagen');
    }
}
ksort($groups);
$months = [1=>'Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
?>
<h1>Administratorkalender</h1>
<section class="ac-settings-card">
    <a class="btn btn-secondary" href="<?=acEsc($base.$start->modify('-1 month')->format('Y-m'))?>">Voriger Monat</a>
    <a class="btn btn-secondary" href="<?=acEsc($base.$end->format('Y-m'))?>">Nächster Monat</a>
    <form method="get" class="mb-3">
        <input type="hidden" name="site" value="rmd-admin-calendar">
        <input type="hidden" name="month" value="<?= acEsc($start->format('Y-m')) ?>">
        <?php foreach (['type'=>['Veranstaltungstyp',$categoryFilter,array_keys($categories)],
            'nation'=>['Nation',$countryFilter,array_keys($nations)],'competition'=>['Wettbewerb',$competitionFilter,array_keys($competitions)]] as $key=>[$label,$selected,$choices]): ?>
            <label><?= acEsc($label) ?><select name="<?= $key ?>"><option value="">Alle</option>
                <?php sort($choices,SORT_NATURAL); foreach ($choices as $choice): ?>
                    <option <?= $choice===$selected?'selected':'' ?>><?= acEsc($choice) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endforeach ?>
        <button type="submit" class="btn btn-secondary">Filtern</button>
    </form>
    <h2><?=acEsc($months[(int)$start->format('n')].' '.$start->format('Y'))?></h2>
    <table class="table" aria-label="Monatsübersicht">
        <thead><tr><?php foreach (['Mo','Di','Mi','Do','Fr','Sa','So'] as $day): ?><th scope="col"><?=$day?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php for ($cursor=$start->modify('-'.((int)$start->format('N')-1).' days'); $cursor<$end;): ?>
            <tr>
            <?php for ($i=0;$i<7;$i++,$cursor=$cursor->modify('+1 day')):
                $key=$cursor->format('Y-m-d'); ?>
                <td><?php if ($cursor>=$start && $cursor<$end): ?>
                    <?php if (isset($groups[$key])): ?><a href="#day-<?=$key?>"><?=$cursor->format('j')?> <small>(<?=count($groups[$key])?>)</small></a>
                    <?php else: ?><?=$cursor->format('j')?><?php endif; ?>
                <?php endif; ?></td>
            <?php endfor; ?>
            </tr>
        <?php endfor; ?>
        </tbody>
    </table>
</section>
<section class="ac-settings-card">
    <h2>Termine</h2>
    <?php if (!$groups): ?><p>Für diesen Monat sind keine Termine hinterlegt.</p><?php endif; ?>
    <?php foreach ($groups as $day=>$events):
        usort($events,static fn($a,$b)=>[$a['time'],$a['category']]<=>[$b['time'],$b['category']]); ?>
        <h3 id="day-<?=$day?>"><?=date('d.m.Y',strtotime($day))?></h3>
        <ul><?php foreach ($events as $event): ?>
            <li style="border-left:4px solid <?= $categories[$event['category']]??'#60748d' ?>;padding-left:.6rem"><time datetime="<?= RmdCompetitionTimes::day($event['time'])->format(DATE_ATOM) ?>"><?= RmdCompetitionTimes::day($event['time'])->format('H:i') ?></time>
                · <?=acEsc($event['category'])?> · <a href="<?=acEsc($event['url'])?>"><?=acEsc($event['label'])?></a></li>
        <?php endforeach; ?></ul>
    <?php endforeach; ?>
</section>
