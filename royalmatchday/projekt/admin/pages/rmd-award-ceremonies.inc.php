<?php
$ceremonyPolicy=RmdAwardCeremony::config($db);
$ceremonyFields=[
    'from_cycle'=>['Ab Saisonzyklus-ID (0 deaktiviert die neue Gala-Planung)',0,2147483647],
    'jury_size'=>['Maximale Anzahl Journalisten',1,100],'nominee_limit'=>['Maximale Anzahl Jury-Nominierungen',1,30],
    'league_gap'=>['Tage vom Abstimmungsende zur Liga-Gala',1,14],'global_gap'=>['Tage von der letzten Liga-Gala zur Golden Night',1,14],
    'season_break'=>['Saisonpause in Tagen',0,21],'hour'=>['Lokale Startstunde',0,23],'stagger'=>['Minuten zwischen Liga-Galas',0,120],
    'segment_seconds'=>['Sekunden pro Kategorie',30,150],'intl_show'=>['Internationale Final-Awards in fmTV (0 oder 1)',0,1],
    'prestige_enabled'=>['Prestigeeffekte nach Balancing freigeben (0 aus, 1 an)',0,1],
    'prestige_days'=>['Dauer der Prestigeeffekte in Tagen',1,30],
    'prestige_market_pct'=>['Marktwert-Zielbonus (%)',0,3],
    'prestige_demand_pct'=>['Zusätzliche Trikotnachfrage (%)',0,15],
    'prestige_reputation_points'=>['Managerreputation (Punkte)',0,5],
    'prestige_fan_interest'=>['Auslandsinteresse je Verein und Saison (0 aus, bis 5 Punkte)',0,5],
];
$program=$query('SELECT C.*,S.name AS season FROM rmd_ceremony C JOIN season_cycle S ON S.id=C.cycle_id
    ORDER BY C.cycle_id DESC,C.scheduled_at,C.id LIMIT 40');
?>
<details class="ac-settings-card" open>
    <summary>Golden Night, Liga-Galas und Elf der Saison</summary>
    <p>Saisonzyklen <?php foreach (array_slice($seasons,0,8) as $season): ?>· <?=(int)$season['id']?> <?=acEsc($season['name'])?> <?php endforeach; ?></p>
    <p><a href="?site=halloffame-admin">Hall of Fame verwalten</a> · <a href="?site=halloffame-award-icons">Trophäenbilder</a> · <a href="?site=season-scheduler">Season Scheduler</a> · <a href="?site=fmtv#fmtv-award-studio">fmTV Award-Teststudio</a></p>
    <form method="post" action="<?=acEsc($url)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <?php foreach ($ceremonyFields as $key=>[$label,$min,$max]): ?>
                <label><?=acEsc($label)?><input type="number" name="<?=acEsc($key)?>" min="<?=$min?>" max="<?=$max?>" value="<?=(int)$ceremonyPolicy[$key]?>" required></label>
            <?php endforeach; ?>
            <label>Formation der Saisonelf<select name="formation">
                <?php foreach (array_keys(RmdCeremonySelection::FORMATIONS) as $formation): ?>
                    <option <?=$formation===$ceremonyPolicy['formation']?'selected':''?>><?=acEsc($formation)?></option>
                <?php endforeach; ?>
            </select></label>
        </div>
        <button class="btn btn-primary" name="award_operation" value="ceremony_policy">Gala-Planung speichern</button>
    </form>
    <?php
    $previewSeason=(int)($_GET['preview_season'] ?? 0);
    $preview=null;
    if ($previewSeason && isset($seasonIds[$previewSeason])) {
        $canonical=$query('SELECT MIN(id) AS id FROM saison WHERE season_cycle_id=?',[$previewSeason])[0]['id'];
        $preview=$canonical ? array_slice(HallOfFameService::ceremonyPlayerRows($db,(int)$canonical),0,30) : [];
    }
    ?>
    <h3>Testberechnung für Ballon-d’Or-Nominierungen</h3>
    <form method="get" action="index.php">
        <input type="hidden" name="site" value="rmd-community-awards">
        <label>Saison<select name="preview_season">
            <?php foreach($seasons as $season): ?><option value="<?=(int)$season['id']?>" <?=(int)$season['id']===$previewSeason?'selected':''?>><?=acEsc($season['name'])?></option><?php endforeach; ?>
        </select></label>
        <button class="btn" type="submit">Kandidaten berechnen</button>
    </form>
    <?php if ($preview !== null): ?>
        <ol><?php foreach($preview as $candidate): ?><li><?=acEsc($candidate['name'].' · '.$candidate['club'])?>
            · <?=number_format((float)$candidate['score'],2,',','.')?> Punkte · <?=(int)$candidate['minutes']?> Min.</li><?php endforeach; ?></ol>
        <?php if (!$preview): ?><p>Für diese Saison sind noch keine qualifizierten Spieler vorhanden.</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($query("SHOW TABLES LIKE 'media_journalist'")):
        $journalists=$query('SELECT J.id,J.name,J.specialization,P.weights FROM media_journalist J
            LEFT JOIN rmd_ceremony_juror P ON P.journalist_id=J.id WHERE J.enabled=1 ORDER BY J.name,J.id');
        $juryId=(int)($_GET['jury_profile'] ?? 0);
        $selectedJuror=array_column($journalists,null,'id')[$juryId] ?? null;
        $criteriaNames=['grade'=>'Durchschnittsnote','production'=>'Positionsleistung','team'=>'Mannschaftserfolg',
            'cup'=>'Pokaleinsätze','consistency'=>'Konstanz','final'=>'Finaleinsätze','fair'=>'Fair Play'];
        ?>
        <h3>Journalistenprofile</h3>
        <form method="get" action="index.php"><input type="hidden" name="site" value="rmd-community-awards">
            <label>Journalist<select name="jury_profile">
                <?php foreach($journalists as $journalist): ?><option value="<?=(int)$journalist['id']?>" <?=(int)$journalist['id']===$juryId?'selected':''?>><?=acEsc($journalist['name'])?></option><?php endforeach; ?>
            </select></label><button class="btn" type="submit">Profil öffnen</button>
        </form>
        <?php if ($selectedJuror):
            $weights=$selectedJuror['weights'] ? RmdAwardCeremony::decode($selectedJuror['weights']) : RmdCeremonySelection::weights($selectedJuror);
            ?>
            <form method="post" action="<?=acEsc($url.'&jury_profile='.$juryId)?>">
                <?=acActionField($acCsrf)?>
                <input type="hidden" name="journalist_id" value="<?=$juryId?>">
                <div class="ac-settings-grid"><?php foreach($criteriaNames as $key=>$label): ?>
                    <label><?=acEsc($label)?> (%)<input type="number" min="0" max="70" required name="jury_<?=acEsc($key)?>" value="<?=(int)$weights[$key]?>"></label>
                <?php endforeach; ?></div>
                <button class="btn" name="award_operation" value="ceremony_profile">Juryprofil speichern</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <details>
        <summary>Gala-Studio · Medienvorschau</summary>
        <p>Die Vorschau verwendet die Bühnenclips der Preisverleihungen. Sie enthält keine Kandidaten oder Gewinner.</p>
        <div class="ac-settings-grid">
            <?php foreach (['intro'=>'Eröffnung','carpet'=>'Roter Teppich','nominees'=>'Nominierte','finalists'=>'Finalisten',
                'trophy'=>'Trophäe','award'=>'Enthüllung','analysis'=>'Analyse','finish'=>'Abschluss'] as $clip=>$label): ?>
                <figure>
                    <figcaption><?=acEsc($label)?></figcaption>
                    <video controls playsinline preload="none" style="width:100%;max-width:28rem" poster="../media/fmtv/awards/stage.webp">
                        <source src="../media/fmtv/awards/<?=acEsc($clip)?>.webm" type="video/webm">
                    </video>
                </figure>
            <?php endforeach; ?>
        </div>
    </details>
    <h3>Terminübersicht</h3>
    <p>Conference League <?=SeasonSchedulerService::conferenceLeagueEnabled($db) ? 'aktiv' : 'deaktiviert'?>. Die Gala-Planung übernimmt die Wettbewerbseinstellung.</p>
    <?php if (!$program): ?><p>Die Terminübersicht füllt sich, sobald die ersten Wettbewerbe abgeschlossen sind.</p><?php endif; ?>
    <ul><?php foreach($program as $event): ?>
        <li><?=acEsc($event['title'].' · '.$event['season'])?> · <?= $event['scheduled_at'] ? date('d.m.Y H:i',(int)$event['scheduled_at']) : 'Wartet auf vorherige Veranstaltungen' ?><?= $event['show_id'] ? ' · fmTV' : ''?>
            <?php if ($event['scope']==='ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db) && $event['scheduled_at']>time()): ?> · Ausgesetzt
            <?php elseif ($event['show_id'] && $event['scheduled_at']>time()): ?>
                <form method="post" action="<?=acEsc($url)?>">
                    <?=acActionField($acCsrf)?>
                    <input type="hidden" name="ceremony_id" value="<?=(int)$event['id']?>">
                    <label>Neuer Termin <input type="datetime-local" name="scheduled_at" required></label>
                    <button class="btn" name="award_operation" value="ceremony_postpone">Gala verschieben</button>
                </form>
            <?php endif; ?>
        </li>
    <?php endforeach; ?></ul>
</details>
