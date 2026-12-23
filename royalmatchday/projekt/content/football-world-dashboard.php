<?php
$flows = $data['transferFlows'];
$cards([
    'Aktive Nationen'=>$n(count($nations)),
    'Aktive Wettbewerbe'=>$n(count($leagues)+count($data['cups'])),
    'Vereine'=>$n(count($clubs)),
    'Spieler'=>$n(array_sum(array_column($clubs,'squad_players'))),
    ($snapshot?'Besetzte Vereine':'Aktive Manager')=>$n($archive && !$snapshot ? null : $data['managers']),
    'Transfers der Saison'=>$n(array_sum(array_column($flows,'transfers'))),
]);
if ($archive && !$snapshot): ?><p class="fw-note">Für diese Saison sind aktuelle Bestandszahlen eingeblendet. Ein Vereinsarchiv ist noch nicht verfügbar.</p><?php endif ?>
<div class="fw-dashboard">
    <div class="fw-dashboard-column">
        <section class="fw-panel"><h3>Führende Nationen</h3><?php
            $ranked = array_filter($nations,static fn($nation)=>$nation['score']!==null);
            $table(['Nation','Index'],array_map(static fn($item)=>[$nationLink($item['code']),$n($item['score'],2)],array_slice($ranked,0,4)));
        ?><p class="fw-more"><?= $a($url('nations'),'Alle Nationen →') ?></p></section>
        <section class="fw-panel"><h3>Stärkste Ligen</h3><?php
            $table(['Liga','Reputation'],array_map(static fn($row)=>[$row[0],$row[2]],$leagueRows(array_slice(array_keys($ranking),0,4))));
        ?><p class="fw-more"><?= $a($url('rankings',['mode'=>'leagues']),'Ligaindex →') ?></p></section>
        <section class="fw-panel"><h3>Wettbewerbe</h3><?php
            $leaders=[];
            foreach ($clubs as $team) {
                if ((int)$team['table_rank']===1) $leaders[$team['league_id']][] = $team;
            }
            $rows=[];
            foreach (array_slice($leagues,0,4,true) as $key=>$item) {
                $leading = $leaders[$key] ?? [];
                $leader = count($leading)===1 && ($snapshot || (int)$leading[0]['points']!==0) ? $clubLink($leading[0]) : '—';
                $rows[] = [$leagueLink($item),$leader];
            }
            $table(['Liga',$snapshot?'Meister':'Tabellenführung'],$rows);
        ?><p class="fw-more"><?= $a($url('competitions'),'Wettbewerbsübersicht →') ?></p></section>
    </div>
    <div class="fw-dashboard-column">
        <section class="fw-panel"><h3>Football World – Aktuell</h3>
            <?php foreach ($data['news'] as $story): ?>
                <article class="fw-news"><i class="icon-file" aria-hidden="true"></i><div>
                    <h4><?= $a($internal('public-article',['artikel'=>$story['slug']]),$story['title']) ?></h4>
                    <?php if (!empty($story['summary'])): ?><p><?= $e($story['summary']) ?></p><?php endif ?>
                </div></article>
            <?php endforeach ?>
            <?php
                $notices = array_filter($data['events'],static fn($event)=>$event['type']!=='match');
                foreach ($data['milestones'] as $moment) {
                    $notices[]=['type'=>'milestone','label'=>'Meilenstein','title'=>$moment['title'],
                        'time'=>(int)$moment['event_date'],'level'=>4,'params'=>['section'=>'heritage','mode'=>'milestones']];
                }
                usort($notices,static fn($a,$b)=>$b['time']<=>$a['time']);
                if ($notices || !$data['news']) $events(array_slice($notices,0,5));
            ?>
            <p class="fw-more"><?= $a($internal('media-center'),'Zum Medienzentrum →') ?></p>
        </section>
        <section class="fw-panel"><h3>World Live</h3>
            <?php require BASE_FOLDER.'/content/football-world-schedule.php'; ?>
            <?php
                $results = array_filter($data['events'],static fn($event)=>$event['type']==='match');
                if ($results): ?><h4 class="fw-analysis-label">Letzte Ergebnisse</h4><?php $events(array_slice($results,0,4));
                elseif (empty($data['schedule']['live']) && empty($data['schedule']['next'])): $noData('Für diese Saison liegen noch keine anstehenden oder abgeschlossenen Spiele vor.'); endif;
            ?>
            <p class="fw-more"><?= $a($url('live'),'Spielbetrieb öffnen →') ?></p>
        </section>
    </div>
    <div class="fw-dashboard-column">
        <section class="fw-panel"><h3>Vereine im Fokus</h3><?php
            $table(['Verein','Club Power Index'],array_map(static fn($club)=>[$clubLink($club),$n($club['score'],2)],array_slice($data['power'],0,4)));
        ?><p class="fw-more"><?= $a($url('rankings',['mode'=>'power']),'Vereinsindex →') ?></p></section>
        <?php if ($data['focusPlayers']): ?>
        <section class="fw-panel"><h3>Spieler im Fokus</h3><?php
            $rows=[];
            foreach ($data['focusPlayers'] as $player) {
                $rows[] = [$nameCell($public?$url('rankings',['mode'=>'players','q'=>$player['name']]):$internal('player',['id'=>$player['id']]),
                    $player['name'],'player',$player['picture']),
                    $money($player['marktwert'])];
            }
            $table(['Spieler','Marktwert'],$rows);
        ?></section><?php endif ?>
        <section class="fw-panel"><h3>Marktbewegungen</h3><?php
            $rows=[];
            foreach (array_slice($data['transferLeaders'],0,3) as $item) {
                $rows[]=[$e($item['player_name']),$e($item['buyer']),$money($item['amount'])];
            }
            $table(['Spieler','Zielverein','Ablöse'],$rows);
        ?><p class="fw-more"><?= $a($url('markets'),'Marktübersicht →') ?></p></section>
        <?php
            $movers = array_filter($ranking,static fn($row)=>$row['delta']!==null && $row['delta']!=0);
            uasort($movers,static fn($a,$b)=>abs($b['delta'])<=>abs($a['delta']));
        if ($movers): ?>
        <section class="fw-panel"><h3>Veränderungen im Ligaindex</h3><?php
            $table(['Liga','Entwicklung'],array_map(static fn($row)=>[$row[0],$row[4]],$leagueRows(array_slice(array_keys($movers),0,4))));
        ?></section><?php endif ?>
        <?php if (!$public && ($fixture=$data['hub']['fixture'] ?? null)): ?>
        <section class="fw-panel"><h3>Mein nächstes Spiel</h3>
            <p class="fw-note">
                <?= $nameCell($internal('team',['id'=>$fixture['match_home_id']]),$fixture['match_home_name'],'club',$fixture['home_logo']) ?>
                <span aria-hidden="true">–</span>
                <?= $nameCell($internal('team',['id'=>$fixture['match_guest_id']]),$fixture['match_guest_name'],'club',$fixture['guest_logo']) ?><br>
                <?= $e(date('d.m.Y · H:i',(int)$fixture['match_date'])) ?> Uhr</p>
            <p class="fw-more"><?= $a($internal('match',['id'=>$fixture['match_id']]),'Spielvorbericht →') ?></p>
        </section><?php endif ?>
        <?php if (!$public && !empty($data['hub']['events'])): ?>
        <section class="fw-panel"><h3>Kommende Veranstaltungen</h3><?php
            $rows=[];
            foreach (array_slice($data['hub']['events'],0,3) as $event) {
                $target = !empty($event['show'])?$internal('home',['fmtv'=>$event['show']]):($event['url'] ?? '');
                $rows[] = [$e(date('d.m. · H:i',$event['at'])),$target?$a($target,$event['title']):$e($event['title'])];
            }
            $table(['Termin','Veranstaltung'],$rows);
        ?><p class="fw-more"><?= $a($url('community-events'),'Community Events →') ?></p></section>
        <?php endif ?>
    </div>
</div>
<?php if (!$public): ?>
    <nav class="fw-links fw-dashboard-links" aria-label="Weitere Bereiche">
        <?= $a($internal('scouting-regions'),'Football Atlas') ?>
        <?= $a($internal('datacenter'),'Wettbewerbsstatistiken') ?>
        <?= $a($url('community-events'),'Community Events') ?>
    </nav>
<?php endif ?>

