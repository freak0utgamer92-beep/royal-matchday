<?php
if (!defined('BASE_FOLDER')) exit;

$leagueLogos=[];
$cupLogos=[];
if (($section??'')==='spielwelt-ligen' && isset($db,$logoUpload) && $db instanceof DbConnection) {
    foreach (RmdSpotlightService::query($db,"SELECT name,land,logo FROM liga WHERE COALESCE(logo,'')<>'' ORDER BY id") as $league) {
        $logo=$logoUpload('league',$league['logo']);
        if ($logo) $leagueLogos[$league['land']][$league['name']]=$logo;
    }
    foreach (RmdSpotlightService::query($db,"SELECT name,logo FROM cup WHERE COALESCE(logo,'')<>'' ORDER BY archived DESC,id") as $cup) {
        $logo=$logoUpload('cup',$cup['logo']);
        if ($logo) $cupLogos[$cup['name']]=$logo;
    }
}
$flag ??= static fn()=> '';
$logoMark ??= static fn()=> '';
$competitionLogo ??= static fn()=> '';
$table = static function (array $table) use ($esc,$asset,$leagueLogos,$cupLogos,$flag,$logoMark,$competitionLogo): void {
    [$caption,$headings,$rows] = $table;
    $collapsed = $table[3] ?? false;
    $aligned=($table[4]??false)===true;
    $rowHeading=$aligned?1:0;
    ?>
    <?php if ($collapsed): ?><details class="pwg-details"><summary><?= $esc($caption) ?></summary><?php endif ?>
    <div class="pwg-table-wrap" tabindex="0" role="region" aria-label="<?= $esc($caption) ?>">
        <table class="pwg-table<?= $aligned?' pwg-competition-table':'' ?>">
            <?php if ($aligned): ?><colgroup><col class="pwg-col-nation"><col class="pwg-col-competition">
                <?php for ($column=2;$column<count($headings);$column++): ?><col><?php endfor ?>
            </colgroup><?php endif ?>
            <caption<?= $collapsed ? ' class="pwg-visually-hidden"' : '' ?>><?= $esc($caption) ?></caption>
            <thead><tr><?php foreach ($headings as $heading): ?><th scope="col"<?= $heading===''?' aria-hidden="true"':'' ?>><?= $esc($heading) ?></th><?php endforeach ?></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr><?php foreach ($row as $i=>$cell): ?>
                    <?php
                    $tag=$i===$rowHeading?'th':'td';
                    $mark='';
                    if ($aligned && in_array($headings[$i],['Nation','Region'],true) && $cell!=='–') {
                        $mark=$flag((string)$cell,$cell==='Europa'?'eu':'');
                    } elseif ($aligned && in_array($headings[$i],['Liga','Pokal','Wettbewerb'],true)) {
                        $url=$headings[$i]==='Liga'
                            ?($leagueLogos[$row[0]][$cell]??'')
                            :($cupLogos[$cell]??$competitionLogo($cell));
                        if (!$url && $headings[$i]==='Liga') {
                            $profile=CompetitionCoreConfiguration::startLeague(['land'=>$row[0],'name'=>$cell]);
                            $known=['DE/1'=>'bundesliga.png','DE/2'=>'2_bundesliga.webp','EN/1'=>'premier_league.png',
                                'ES/1'=>'la_liga.png','IT/1'=>'serie_a.png','FR/1'=>'ligue_1.png','TR/1'=>'super_lig.png','PT/1'=>'liga_portugal.png'];
                            $file=$profile ? ($known[$profile['country'].'/'.$profile['tier']]??'') : '';
                            if ($file && is_file(BASE_FOLDER.'/img/league-awards-logos/'.$file)) $url=$asset('img/league-awards-logos/'.$file);
                        }
                        if (!$url && $headings[$i]!=='Liga') {
                            $studio=FmtvMedia::studioId($cell);
                            $path=$cell==='Youth League'?'img/rmd-youth-league.png':
                                ($studio?'media/fmtv/pack-v1/competitions/'.$studio.'/competition-logo.png':'');
                            if ($path && is_file(BASE_FOLDER.'/'.$path)) $url=$asset($path);
                        }
                        $mark=$logoMark($url,'competitions');
                    }
                    ?>
                    <<?= $tag ?><?= $tag==='th'?' scope="row"':'' ?>><?php if ($aligned && in_array($headings[$i],['Nation','Region','Liga','Pokal','Wettbewerb'],true)): ?>
                        <span class="pwg-competition-cell"><span class="pwg-competition-mark" aria-hidden="true"><?= $mark ?></span><span><?= $esc($cell) ?></span></span>
                    <?php else: ?><?= $esc($cell) ?><?php endif ?></<?= $tag ?>>
                <?php endforeach ?></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if ($collapsed): ?></details><?php endif ?>
    <?php
};
?>
<article class="pw-container pw-subpage pw-world-wide pwg">
    <header class="pwg-hero" style="--pwg-cover:url('<?= $esc($asset($guide['image'])) ?>')">
        <p class="pwg-kicker"><?= $esc($sectionTitle) ?></p>
        <h1><?= $esc($guide['title']) ?></h1>
        <p class="pwg-intro"><?= $esc($guide['intro']) ?></p>
    </header>
    <?php if (!empty($guide['facts'])): ?>
        <dl class="pwg-facts">
            <?php foreach ($guide['facts'] as $value=>$label): ?><div><dt><?= $esc($label) ?></dt><dd><?= $esc($value) ?></dd></div><?php endforeach ?>
        </dl>
    <?php endif ?>
    <?php if (isset($db) && $db instanceof DbConnection && RmdCompetitionTimes::ready($db)):
        $timings=RmdCompetitionTimes::settings($db);
        $intl=[];
        foreach (RmdCompetitionTimes::INTERNATIONAL as $key=>[$name,$default]) {
            [$time,,$from]=$timings['international'][$key];
            $intl[]=['Europa',$name,$time.' Uhr',$key==='sc' && !$from?'Vorgesehen, noch nicht eingeführt':($key==='yl'?'Direkte Simulation':'Live-Spiel')];
        }
        usort($intl,static fn($a,$b)=>strcmp($a[2],$b[2]));
        ?>
        <section class="pw-panel pwg-chapter">
            <h2>Standard-Spielzeiten</h2>
            <p>Alle Angaben gelten in der Zeitzone Europe/Berlin. Verlegte Spiele stehen mit ihrem tatsächlichen Termin im Spielplan.</p>
            <?php if (($section??'')==='spielwelt-ligen'):
                $publicLeagueTimes=[]; $publicNations=[];
                $currentCycle=RmdSpotlightService::query($db,"SELECT name FROM season_cycle WHERE status='active' ORDER BY id DESC LIMIT 1")[0]??[];
                $currentSequence=RmdCompetitionTimes::sequence((string)($currentCycle['name']??''));
                foreach (RmdCompetitionTimes::leagues($db,$currentSequence) as $league) {
                    if ($league['visibility_mode']!=='active') continue;
                    $publicLeagueTimes[]=[$league['land'],$league['name'],$league['rmd_kickoff_time'].' Uhr',''];
                    $publicNations[RmdCompetitionTimes::country($league['land'])]=true;
                }
                usort($publicLeagueTimes,static fn($a,$b)=>strcmp($a[2],$b[2]));
                $table(['Aktive Profiligen',['Nation','Liga','Anstoß',''],$publicLeagueTimes,false,true]);
                $cups=[];
                foreach ($timings['cup'] as $key=>[$time,$final]) $cups[]=[
                    CompetitionCoreConfiguration::NATIONS[$key][0],CompetitionCoreConfiguration::NATIONS[$key][3],isset($publicNations[$key])?$time.' Uhr':'–',$final.' Uhr'];
                $table(['Nationale Pokale',['Nation','Pokal','Anstoß','Finale'],$cups,false,true]);
            endif;
            $table(['Internationale Wettbewerbe',['Region','Wettbewerb','Anstoß','Austragung'],$intl,false,true]); ?>
        </section>
    <?php endif ?>
    <?php $showRewards=isset($db) && $db instanceof DbConnection && RmdCompetitionRewards::ready($db)
        && in_array($section??'',['spielwelt-ligen','spielwelt-international'],true);
    if ($showRewards):
        $cycle=(int)(RmdSpotlightService::query($db,"SELECT id FROM season_cycle WHERE status='active' ORDER BY id DESC LIMIT 1")[0]['id']??0);
        $rewardKinds=$section==='spielwelt-ligen'?['Profiliga','Nationaler Pokal','Jugendliga','Reserve']:['International','Youth League']; ?>
        <section class="pw-panel pwg-chapter">
            <h2>Preisgelder &amp; Prämien</h2>
            <p>Die Beträge gelten für die angezeigte Saison. Vor dem Saisonstart siehst du die vorgesehenen Prämien.</p>
            <?php foreach (RmdCompetitionRewards::overview($db,$cycle,true) as $reward):
                if (!in_array($reward['kind'],$rewardKinds,true)) continue;
                $rows=[];
                foreach (RmdCompetitionRewards::displayAwards($reward['rules']) as $label=>$amount) {
                    if ($amount>0) $rows[]=[$label,number_format($amount,0,',','.').' €'];
                }
                if ($rows) $table([$reward['nation'].' · '.$reward['name'],['Vergütung','Betrag'],$rows,true]);
            endforeach ?>
        </section>
    <?php endif ?>
    <?php foreach ($guide['chapters'] as $chapter):
        if ($showRewards && in_array($chapter['title'],['Spiel-, Platzierungs- und Aufstiegsprämien','Internationale Preisgelder'],true)) continue;
        if ($showRewards && $chapter['title']==='Pokalauslosungen und Preisgelder') {
            $chapter['title']='Pokalauslosungen';
            unset($chapter['tables'],$chapter['callout']);
        }
    ?>
        <section class="pw-panel pwg-chapter">
            <h2><?= $esc($chapter['title']) ?></h2>
            <?php if (isset($chapter['lead'])): ?><p class="pwg-lead"><?= $esc($chapter['lead']) ?></p><?php endif ?>
            <?php foreach ($chapter['text']??[] as $paragraph): ?><p><?= $esc($paragraph) ?></p><?php endforeach ?>
            <?php if (isset($chapter['image'])): ?>
                <figure class="pwg-figure"><img src="<?= $esc($asset($chapter['image'])) ?>" alt="" loading="lazy">
                    <figcaption><?= $esc($chapter['caption']) ?></figcaption></figure>
            <?php endif ?>
            <?php if (isset($chapter['cards'])): ?>
                <div class="pwg-cards">
                    <?php foreach ($chapter['cards'] as $card): ?>
                        <div><?php if (isset($card[2])): ?><img src="<?= $esc($asset($card[2])) ?>" width="64" height="80" alt="" loading="lazy"><?php endif ?>
                            <h3><?= $esc($card[0]) ?></h3><p><?= $esc($card[1]) ?></p></div>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
            <?php foreach ($chapter['tables']??[] as $definition) $table($definition); ?>
            <?php if (isset($chapter['steps'])): ?>
                <ol class="pwg-steps"><?php foreach ($chapter['steps'] as [$phase,$summary]): ?>
                    <li><strong><?= $esc($phase) ?></strong><p><?= $esc($summary) ?></p></li>
                <?php endforeach ?></ol>
            <?php endif ?>
            <?php if (isset($chapter['callout'])): ?>
                <aside class="pwg-callout"><strong><?= $esc($chapter['callout'][0]) ?></strong><p><?= $esc($chapter['callout'][1]) ?></p></aside>
            <?php endif ?>
            <?php if (isset($chapter['after'])): ?><p><?= $esc($chapter['after']) ?></p><?php endif ?>
            <?php if (isset($chapter['widget'])) require __DIR__.'/public-world-guide-calculators.php'; ?>
        </section>
    <?php endforeach ?>
</article>
