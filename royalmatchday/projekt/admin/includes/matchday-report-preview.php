<?php
$reportUrl=static fn(array $args=[])=>'?'.http_build_query(['site'=>$site,'report_tab'=>'preview']+$args).'#rmd-matchday-test';
$fictional=($_GET['report_source']??'fictional')!=='world';
if ($fictional) {
    $editorId=(int)$admin['id'];
    $editorToken=(string)($_SESSION['admincenter_csrf']??'');
    $editorCanWrite=!empty($admin['r_admin']) && empty($admin['r_demo']) && $editorToken!=='';
    $showNewsActions=false;
    $editorUrl=$reportUrl();
    $editorWebsite=$autoNewsWebSoccer;
    echo '<p><a class="btn btn-secondary" href="'.acEsc($reportUrl(['report_source'=>'world'])).'">Vorhandene Spielweltdaten</a></p>';
    if (!empty($enableForumTest)) {
        echo '<form method="post" action="'.acEsc($reportUrl()).'"><input type="hidden" name="action" value="test_comp_auto_news_forum"><input type="hidden" name="admincenter_csrf" value="'.acEsc($editorToken).'"><label>Fiktives Szenario <select name="report_scenario">';
        foreach (MatchdayReportDemo::SCENARIOS as $key=>$name) echo '<option value="'.acEsc($key).'">'.acEsc($name).'</option>';
        echo '</select></label> <button class="btn btn-secondary">Vor- und Nachbericht im internen Testforum veröffentlichen</button></form>';
    }
    require BASE_FOLDER.'/content/matchday-test-editor.php';
    return;
}
$reportLeague=max(0,(int)($_GET['report_league']??0));
$reportSeason=max(0,(int)($_GET['report_season']??0));
$reportCompetitions=RmdSpotlightService::query($db,"SELECT DISTINCT L.id,L.land,L.name FROM liga L JOIN spiel M ON M.liga_id=L.id WHERE M.spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY L.land,L.name,L.id");
$reportSeasons=$reportLeague?RmdSpotlightService::query($db,"SELECT DISTINCT S.id,S.name FROM saison S JOIN spiel M ON M.saison_id=S.id WHERE M.liga_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY S.id DESC",[$reportLeague]):[];
$rounds=$reportSeason?RmdSpotlightService::query($db,"SELECT MIN(M.id) AS seed,M.spieltag,M.spieltyp,M.pokalname,M.pokalrunde,M.pokalgruppe,
    COUNT(*) AS fixtures FROM spiel M WHERE M.saison_id=? AND M.liga_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
    GROUP BY M.spieltag,M.spieltyp,M.pokalname,M.pokalrunde,M.pokalgruppe ORDER BY M.spieltyp,M.pokalname,M.spieltag",[$reportSeason,$reportLeague]):[];
$seed=max(0,(int)($_POST['report_seed']??0));
$review=($_POST['report_kind']??'review')==='review';
$editMatch=max(0,(int)($_POST['report_match']??0));
$body=is_string($_POST['report_text']??null)?trim($_POST['report_text']):'';
$headline=is_string($_POST['report_headline']??null)?trim($_POST['report_headline']):'';
$html='';$error='';$fixtures=[];
if (($_POST['action']??'')==='preview_matchday_report') {
    try {
        if (empty($admin['r_admin']) || !empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($_SESSION['admincenter_csrf']??'')) {
            throw new DomainException('Die Testvorschau ist für diese Anfrage nicht freigegeben.');
        }
        if (!isset(array_column($rounds,null,'seed')[$seed])) throw new DomainException('Bitte einen Spieltag oder eine Runde dieser Saison wählen.');
        $fixtures=MatchdayReport::fixtures($db,$seed);
        $competition=$fixtures[0]['pokalname']?:array_column($reportCompetitions,'name','id')[$reportLeague];
        $draft=MatchdayReport::draft($fixtures,$competition,$review);
        foreach ($draft['blocks'] as &$block) if (($block['content']['spiel_id']??0)===$editMatch) {
            if ($headline!=='') $block['content']['heading']=mb_substr($headline,0,240);
            if ($body!=='') { $block['content']['text']=$body; $block['content']['auto_text']=false; }
        }
        unset($block);
        $article=['liga_id'=>$reportLeague,'category'=>$review?LeagueNewsDataService::CAT_SPIELTAG_BERICHT:LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU,
            'title'=>$draft['title'],'cup_pokalname'=>$fixtures[0]['pokalname']??'','test'=>true];
        $html=MatchdayReport::render($autoNewsWebSoccer,$db,$article,$draft['blocks']);
    } catch (DomainException $exception) { $error=$exception->getMessage(); }
}
?>
<section class="ac-settings-card" id="rmd-matchday-test">
    <h2>Testbericht erstellen</h2>
    <p><a class="btn btn-secondary" href="<?= acEsc($reportUrl()) ?>">Fiktiven Spieltag öffnen</a></p>
    <p>Interne Vorschau mit den vorhandenen Spielweltdaten. Die Vorschau speichert und veröffentlicht keinen Bericht.</p>
    <?php if ($error): ?><p role="alert"><?= acEsc($error) ?></p><?php endif ?>
    <form method="get" action="index.php#rmd-matchday-test" class="row g-3">
        <input type="hidden" name="site" value="<?= acEsc($site) ?>"><input type="hidden" name="report_tab" value="preview"><input type="hidden" name="report_source" value="world">
        <label class="col-md-5">Wettbewerb / zugehörige Liga<select class="form-select" name="report_league"><option value="0">Bitte wählen</option><?php foreach ($reportCompetitions as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (int)$item['id']===$reportLeague?'selected':'' ?>><?= acEsc($item['land'].' · '.$item['name']) ?></option><?php endforeach ?></select></label>
        <label class="col-md-4">Saison<select class="form-select" name="report_season"><option value="0">Bitte wählen</option><?php foreach ($reportSeasons as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (int)$item['id']===$reportSeason?'selected':'' ?>><?= acEsc($item['name']) ?></option><?php endforeach ?></select></label>
        <div class="col-md-3 align-self-end"><button class="btn btn-secondary">Auswahl laden</button></div>
    </form>
    <?php if ($rounds): ?>
    <form method="post" action="<?= acEsc($reportUrl(['report_source'=>'world','report_league'=>$reportLeague,'report_season'=>$reportSeason])) ?>" class="row g-3 mt-2">
        <input type="hidden" name="action" value="preview_matchday_report"><input type="hidden" name="admincenter_csrf" value="<?= acEsc($_SESSION['admincenter_csrf']??'') ?>">
        <label class="col-md-6">Spieltag / Runde<select class="form-select" name="report_seed" required><?php foreach ($rounds as $round): ?><option value="<?= (int)$round['seed'] ?>" <?= (int)$round['seed']===$seed?'selected':'' ?>><?= acEsc(trim(($round['pokalname']??'').' '.($round['pokalrunde']??'').' '.($round['pokalgruppe']??'')).' · '.(int)$round['spieltag'].'. Spieltag') ?></option><?php endforeach ?></select></label>
        <label class="col-md-6">Berichtsart<select class="form-select" name="report_kind"><option value="preview" <?= !$review?'selected':'' ?>>Vorbericht</option><option value="review" <?= $review?'selected':'' ?>>Nachbericht</option></select></label>
        <?php if ($fixtures): ?>
            <label class="col-12">Begegnung für individuellen Text<select class="form-select" name="report_match"><option value="0">Bitte wählen</option><?php foreach ($fixtures as $fixture): ?><option value="<?= (int)$fixture['id'] ?>" <?= (int)$fixture['id']===$editMatch?'selected':'' ?>><?= acEsc($fixture['home_name'].' – '.$fixture['guest_name']) ?></option><?php endforeach ?></select></label>
            <label class="col-12">Individuelle Überschrift<input class="form-control" name="report_headline" value="<?= acEsc($headline) ?>" maxlength="240"></label>
            <label class="col-12">Individueller Bericht<textarea class="form-control" name="report_text" rows="9"><?= acEsc($body) ?></textarea></label>
        <?php endif ?>
        <div class="col-12"><button class="btn btn-primary" <?= !empty($admin['r_demo'])?'disabled':'' ?>>Vorschau erzeugen</button></div>
    </form>
    <?php elseif ($reportSeason): ?><p>Für die Auswahl liegen keine angesetzten Pflichtspiele vor.</p><?php endif ?>
    <?php if ($html): ?><div class="mt-3"><?= $html ?></div><?php endif ?>
</section>
