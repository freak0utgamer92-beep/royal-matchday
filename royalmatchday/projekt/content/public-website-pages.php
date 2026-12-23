<?php
if (!defined('BASE_FOLDER')) exit;
if (in_array($section,['clubs','directory'],true)):
    $clubId = max(0, (int) ($_GET['verein'] ?? ($_SESSION['public_confirmed_wish'] ?? 0)));
    unset($_SESSION['public_confirmed_wish']);
    $selected = $clubId ? (array_column($clubs,null,'team_id')[$clubId] ?? null) : null;
    $query = trim(mb_substr((string) ($_GET['suche'] ?? ''),0,80));
    $country = (string) ($_GET['land'] ?? $_GET['country'] ?? '');
    $leagueId = max(0, (int) ($_GET['liga'] ?? $_GET['league'] ?? 0));
    $size = (string) ($_GET['groesse'] ?? '');
    $mode = array_key_exists((string) ($_GET['verfuegbar'] ?? ''),$clubModes) ? (string) $_GET['verfuegbar'] : '';
    $countries = array_unique(array_filter(array_column($leagues,'land')));
    sort($countries,SORT_NATURAL);
    ?>
    <?php if ($section==='clubs'): ?>
        <section class="pw-panel pw-detail" aria-labelledby="pw-free-club-protection">
            <h2 id="pw-free-club-protection">Was du bei der Vereinsübernahme erhältst</h2>
            <p>Du übernimmst den Verein mit seinem aktuellen Kontostand, seinem Kader, den vorhandenen Anlagen und den gespeicherten Gehaltsvereinbarungen. Die Vertragsrestlaufzeiten laufen ab dem Tag deiner Übernahme weiter.</p>
            <p>Während einer Vakanz sind Gehälter und laufende automatische Kosten ausgesetzt. Die Verbandssteuer übernimmt das System. Regulär erwirtschaftete Prämien, Zuschauer- und Sponsoringeinnahmen bleiben dem Verein erhalten. Spiele, Spielerentwicklung und Alterung laufen weiter.</p>
            <p>Deine Verantwortung für neue Gehälter, laufende Kosten und künftige Steuertermine beginnt mit der Übernahme. Aus der Schutzzeit entstehen keine Nachzahlungen.</p>
        </section>
    <?php endif ?>
    <?php if ($clubId): ?>
        <?php if ($selected): ?>
        <article class="pw-panel pw-detail">
            <a href="<?= $esc($link($section==='directory'?'public-directory':'public-clubs')) ?>">← Vereinsübersicht</a>
            <?php $crest = basename((string) ($selected['team_picture'] ?? '')); if ($crest && is_file(BASE_FOLDER.'/uploads/club/'.$crest)): ?><img class="pw-detail-crest" width="88" height="88" src="<?= $esc($asset('uploads/club/'.rawurlencode(basename($crest)))) ?>" alt=""><?php endif ?>
            <h2><?= $esc($selected['team_name']) ?></h2>
            <p><?= $esc($countryName($selected['league_country'])) ?> · <?= $esc($selected['league_name']) ?></p>
            <?php if (!empty($selected['stadium_picture']) && is_file(BASE_FOLDER.'/uploads/stadium/'.basename($selected['stadium_picture']))): ?><img class="pw-club-stadium" src="<?= $esc($asset('uploads/stadium/'.rawurlencode(basename($selected['stadium_picture'])))) ?>" alt="Stadion von <?= $esc($selected['team_name']) ?>" loading="lazy"><?php endif ?>
            <dl class="pw-facts">
                <div><dt>Kaderwert</dt><dd><?= $number($selected['squad_marketvalue']) ?> €</dd></div>
                <div><dt>Kadergröße</dt><dd><?= $number($selected['squad_players']) ?> Spieler</dd></div>
                <div><dt>Vereinsgröße nach Kaderwert</dt><dd><?= $esc($selected['size']) ?></dd></div>
                <div><dt>Aktuelle Tabellenposition</dt><dd><?= (int) $selected['table_rank'] ?></dd></div>
            </dl>
            <p><span class="pw-pill <?= $esc($selected['availability']) ?>"><?= $esc($clubModes[$selected['availability']] ?? '') ?></span>
                <?= $selected['deadline'] ? ' · '.$esc($selected['deadline']) : '' ?></p>
            <?php if (in_array($selected['availability'],['direct','application'],true)): ?>
                <?php if (!$isGuest): ?><a class="pw-button pw-primary" href="<?= $esc($link('freeclubs',['country'=>$selected['league_country'],'league'=>$selected['league_id']])) ?>"><?= $selected['availability']==='application' ? 'Zur Bewerbung' : 'Zur Vereinsübernahme' ?></a>
                <?php else: ?><a class="pw-button pw-primary" data-login href="<?= $esc($link('login')) ?>">Anmelden</a>
                <?php if ($registration && PublicWebsiteEnrollment::open($registerMode) && $registration===$link('register') && $canWishForClub($selected['team_id'])): ?>
                    <form class="pw-wish" action="<?= $esc($link('public-wish')) ?>" method="post">
                        <input name="website_csrf" type="hidden" value="<?= $esc(PublicWebsiteEnrollment::token()) ?>">
                        <input name="verein" type="hidden" value="<?= (int) $selected['team_id'] ?>">
                        <button class="pw-button pw-light">Verein vormerken und registrieren</button>
                    </form>
                <?php elseif ($registration): ?><a class="pw-button pw-light" href="<?= $esc($registration) ?>"><?= $esc($registerLabel) ?></a><?php endif ?>
                <?php endif ?>
            <?php endif ?>
        </article>
        <?php else: if (!$dataError) http_response_code(404); ?><p class="pw-panel pw-empty"><?= $dataError ? 'Vereinsdaten sind gerade nicht verfügbar.' : 'Der Verein ist derzeit nicht öffentlich zur Übernahme ausgeschrieben.' ?></p><?php endif ?>
    <?php else: ?>
        <form class="pw-panel pw-filters" method="get" action="<?= $esc($root) ?>">
            <input type="hidden" name="page" value="<?= $esc($publicRoute) ?>">
            <label>Verein suchen<input name="suche" type="search" value="<?= $esc($query) ?>" placeholder="Vereinsname"></label>
            <label>Nation<select name="land"><option value="">Alle Nationen</option>
                <?php foreach ($countries as $code): ?><option value="<?= $esc($code) ?>" <?= $code===$country ? 'selected' : '' ?>><?= $esc($countryName($code)) ?></option><?php endforeach ?></select></label>
            <label>Liga<select name="liga"><option value="">Alle Ligen</option>
                <?php foreach ($leagues as $league): ?><option value="<?= (int) $league['id'] ?>" <?= (int) $league['id']===$leagueId ? 'selected' : '' ?>><?= $esc($league['name']) ?></option><?php endforeach ?></select></label>
            <label>Vereinsgröße<select name="groesse"><option value="">Alle Vereinsgrößen</option>
                <?php foreach (['Klein','Mittel','Groß'] as $item): ?><option <?= $item===$size ? 'selected' : '' ?>><?= $esc($item) ?></option><?php endforeach ?></select></label>
            <label>Verfügbarkeit<select name="verfuegbar"><option value="">Alle Übernahmemodelle</option>
                <?php foreach ($clubModes as $key=>$item): ?><option value="<?= $esc($key) ?>" <?= $key===$mode ? 'selected' : '' ?>><?= $esc($item) ?></option><?php endforeach ?></select></label>
            <button class="pw-button pw-primary">Suchen</button>
        </form>
        <?php
        $results = array_filter($clubs,static fn($club) =>
            ($query==='' || mb_stripos($club['team_name'],$query)!==false)
            && ($country==='' || $country===$club['league_country'])
            && (!$leagueId || $leagueId===(int) $club['league_id'])
            && ($size==='' || $size===$club['size'])
            && ($mode==='' || $mode===$club['availability'])
        );
        ?>
        <?php if ($results): ?><p class="pw-muted"><?= $number(count($results)) ?> Vereine gefunden</p><div class="pw-club-grid">
            <?php foreach ($results as $club) $clubCard($club,true); ?>
        </div><?php else: ?><p class="pw-panel pw-empty"><?= $dataError ? 'Vereinsdaten sind gerade nicht verfügbar.' : 'Für diese Auswahl wurden keine Vereine gefunden.' ?></p><?php endif ?>
    <?php endif ?>
<?php elseif ($section==='world'): ?>
    <?= FootballWorldService::render($db,$website,$_GET,true) ?>
<?php elseif ($section==='results'): require BASE_FOLDER.'/content/public-website-world.php'; ?>
<?php elseif ($section==='stats'): ?>
    <form method="get" action="<?= $esc($root) ?>" class="pw-panel pw-block pw-season-filter">
        <input type="hidden" name="page" value="public-stats">
        <?php if ($seasons): ?><label>Saison <select name="saison">
        <?php foreach ($seasons as $season): ?><option value="<?= (int) $season['id'] ?>" <?= $seasonId===(int)$season['id']?'selected':'' ?>><?= $esc($season['name']) ?></option><?php endforeach ?>
        </select></label> <button class="pw-button pw-light">Anzeigen</button><?php endif ?>
        <p>Registrierungen, freie Vereine und Online-Manager geben den aktuellen Stand wieder.</p>
    </form>
    <div class="pw-stats" aria-label="Spielwelt in Zahlen">
        <?php foreach ($config['stats'] as $key=>$label): if (!isset($stats[$key])) continue; ?>
            <div class="pw-stat"><?= $icon($key) ?><div><strong><?= $number($stats[$key]) ?></strong><span><?= $esc($label) ?></span></div></div>
        <?php endforeach ?>
    </div>
<?php elseif ($section==='technology'): require BASE_FOLDER.'/content/public-website-technology.php'; ?>
<?php elseif ($section==='features'): require BASE_FOLDER.'/content/public-website-features.php'; ?>
<?php elseif ($section==='diary'): ?>
    <?php $category = (string) ($_GET['kategorie'] ?? ''); ?>
    <p>Begleite uns auf dem Weg zum Anpfiff.</p>
    <nav class="pw-categories" aria-label="Beitragskategorien">
        <a class="pw-button <?= $category==='' ? 'pw-primary' : 'pw-light' ?>" href="<?= $esc($link('public-diary')) ?>">Alle Beiträge</a>
        <?php foreach (PublicWebsiteService::categories() as $item): ?><a class="pw-button <?= $category===$item ? 'pw-primary' : 'pw-light' ?>" href="<?= $esc($link('public-diary',['kategorie'=>$item])) ?>"><?= $esc($item) ?></a><?php endforeach ?>
    </nav>
    <div class="pw-feature-grid">
    <?php $shown=0; foreach ($posts as $item): if ($category && $category!==$item['category']) continue; $shown++; ?>
        <article class="pw-panel pw-feature">
            <?php if ($img=$coverUrl($item['cover'])): ?><img src="<?= $esc($img) ?>" alt="" loading="lazy"><?php endif ?>
            <div><small><?= $esc($item['category']) ?> · <?= $esc(date('d.m.Y',$item['publish_at'])) ?></small><h2><?= $esc($item['title']) ?></h2>
                <p><?= $esc($item['summary']) ?></p><a href="<?= $esc($link('public-article',['artikel'=>$item['slug']])) ?>">Beitrag lesen →</a></div>
        </article>
    <?php endforeach ?>
    <?php if (!$shown): ?><p class="pw-panel pw-empty">In dieser Auswahl sind noch keine Beiträge veröffentlicht.</p><?php endif ?>
    </div>
<?php elseif ($section==='article'): ?>
    <article class="pw-panel pw-article">
        <?php if ($post && ($img=$coverUrl($post['cover']))): ?><img class="pw-article-cover" src="<?= $esc($img) ?>" <?= $mediaAttrs($post['cover']) ?>><?php endif ?>
        <div>
            <a href="<?= $esc($link('public-diary')) ?>">← Entwicklertagebuch</a>
            <?php if ($post): ?>
                <p class="pw-article-category"><?= $esc($post['category']) ?></p><h1><?= $esc($post['title']) ?></h1>
                <?php preg_match_all('/[\p{L}\p{N}]+/u',strip_tags($post['body']),$words); ?>
                <p class="pw-muted"><?= $post['author'] ? $esc($post['author']).' · ' : '' ?><?= $esc(date('d.m.Y',$post['publish_at'])) ?> · <?= max(1,(int) ceil(count($words[0])/220)) ?> Min. Lesezeit</p>
                <p class="pw-article-intro"><?= $esc($post['summary']) ?></p>
                <div class="pw-rich"><?= PublicWebsiteService::cleanHtml($post['body']) ?></div>
                <?php $relatedFeatures=array_filter($projectFeatures,static fn($item)=>in_array((int)$post['id'],array_map('intval',array_merge($item['post_ids'],array_column($item['parts'],'post_id'))),true)); ?>
                <?php if ($relatedFeatures): ?><nav aria-label="Zugehörige Features"><h2>Zugehörige Features</h2><ul>
                    <?php foreach ($relatedFeatures as $key=>$feature): ?><li><a href="<?= $esc($link('public-features').'#'.$key) ?>"><?= $esc($feature['title']) ?></a></li><?php endforeach ?>
                </ul></nav><?php endif ?>
                <div class="pw-article-actions">
                    <button type="button" class="pw-button pw-light" data-share-url="<?= $esc($origin ? $absolute($canonical) : $canonical) ?>">Beitrag teilen</button>
                    <span role="status" data-share-status></span>
                    <?php if ($post['forum_url']): ?><a class="pw-button pw-primary" href="<?= $esc($post['forum_url']) ?>">Im Forum diskutieren</a><?php endif ?>
                </div>
                <?php $related = array_values(array_filter($site->posts(false,'',false),static fn($item)=>$item['id']!==$post['id'] && $item['category']===$post['category'])); ?>
                <?php if ($related): ?><h2>Weitere Beiträge</h2><ul>
                    <?php foreach (array_slice($related,0,3) as $item): ?><li><a href="<?= $esc($link('public-article',['artikel'=>$item['slug']])) ?>"><?= $esc($item['title']) ?></a></li><?php endforeach ?>
                </ul><?php endif ?>
            <?php else: ?><h1>Beitrag nicht gefunden</h1><?php endif ?>
        </div>
    </article>
<?php elseif ($section==='community'): ?>
    <section class="pw-panel pw-block pw-dark"><h2>Von der Community. Für die Community.</h2>
        <p>Tausche dich mit anderen Managern aus und bringe deine Ideen für <?= $esc($projectName) ?> ein.</p>
        <div class="pw-community-grid">
        <?php if ($config['links']['discord']): ?><div><h3>Discord</h3><a class="pw-button pw-primary" href="<?= $esc($config['links']['discord']) ?>">Discord beitreten</a></div><?php endif ?>
        <?php if ($config['links']['forum']): ?><div><h3>Community-Forum</h3><a class="pw-button pw-light" href="<?= $esc(str_starts_with($config['links']['forum'],'http') ? $config['links']['forum'] : $asset($config['links']['forum'])) ?>">Zum Forum</a></div><?php endif ?>
        </div>
    </section>
<?php elseif ($section==='faq'): ?>
    <section class="pw-panel pw-block">
    <?php
    $faqGroups = [];
    if ($config['project']['launch']) $faqGroups['Allgemein'][] = ['Wann startet '.$projectName.'?','Derzeit geplant: '.$config['project']['launch'].'.'];
    foreach ($config['faq'] as $row) {
        if (isset($row[3]) && !$row[3]) continue;
        $faqGroups[($row[2] ?? '') ?: 'Allgemein'][] = $row;
    }
    ?>
    <?php foreach ($faqGroups as $group=>$questions): ?>
        <?php if (count($faqGroups)>1): ?><h2><?= $esc($group) ?></h2><?php endif ?>
        <?php foreach ($questions as [$question,$answer]): ?>
            <details class="pw-accordion"><summary><?= $esc($question) ?></summary><p><?= nl2br($esc($answer)) ?></p></details>
        <?php endforeach ?>
    <?php endforeach ?>
    <?php if (!$faqGroups): ?><p>Derzeit sind keine Fragen veröffentlicht.</p><?php endif ?>
    </section>
<?php elseif ($section==='roadmap'): require BASE_FOLDER.'/content/public-website-roadmap.php'; ?>
<?php elseif ($section==='interest'): require BASE_FOLDER.'/content/public-website-interest.php'; ?>
<?php elseif ($section==='auth'): ?>
    <?= $publicAuthContent ?>
<?php elseif ($section==='login'): ?>
    <section class="pw-auth pw-panel"><h1>Willkommen zurück</h1>
        <p>Melde dich an und übernimm wieder das Kommando.</p>
        <?php foreach ($website->getFrontMessages() as $message): ?>
            <div class="pw-message" role="status"><strong><?= $esc($message->title) ?></strong> <?= $esc(strip_tags($message->message)) ?></div>
        <?php endforeach ?>
        <?php $loginForm('page'); ?>
        <p><a href="<?= $esc($link('help-center',['view'=>'contact'])) ?>">Hilfe &amp; Kontakt</a></p>
    </section>
<?php endif ?>

