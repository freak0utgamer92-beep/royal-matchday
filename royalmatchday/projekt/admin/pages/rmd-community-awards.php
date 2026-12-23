<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdCommunityAwards.class.php';
require_once BASE_FOLDER.'/classes/services/RmdAwardDelivery.class.php';
require_once BASE_FOLDER.'/classes/services/RmdAwardResults.class.php';
require_once BASE_FOLDER.'/classes/services/RmdLeagueAwardScheduler.class.php';
require_once BASE_FOLDER.'/classes/services/RmdCeremonyProgram.class.php';

echo '<h1>Award Center</h1>';
if (!RmdCommunityAwards::ready($db)) {
    echo '<p>Die Award-Tabellen werden durch Migration <code>202612020001</code> eingerichtet. <a href="?site=database-migrations#rmd-migrations">Datenbank-Migrationen öffnen</a></p>';
    return;
}
$query = static fn($sql, $args = []) => RmdCommunityAwards::query($db, $sql, $args);
$seasons = $query('SELECT id,name FROM season_cycle ORDER BY id DESC');
$leagues = $query('SELECT id,name,land FROM liga WHERE is_reserve=0 ORDER BY land,name');
$countries = array_unique(array_filter(array_column($leagues, 'land')));
$seasonIds = array_column($seasons, 'name', 'id');
$leagueRows = array_column($leagues, null, 'id');
$id = max(0, (int)($_GET['id'] ?? 0));
$url = 'index.php?site=rmd-community-awards';
$deliveryReady = RmdAwardDelivery::ready($db);
$resultsReady = RmdAwardResults::ready($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['admincenter_csrf'] ?? null;
    if (!empty($admin['r_demo']) || !is_string($csrf) || !hash_equals($acCsrf, $csrf)) {
        http_response_code(403);
        echo '<p>Bitte das Formular erneut öffnen.</p>';
        return;
    }
    try {
        if (($_POST['award_operation'] ?? '') === 'settle' && $resultsReady) {
            RmdAwardGala::prepare($db);
            RmdAwardResults::settle($website,$db,$id,true);
        } elseif (($_POST['award_operation'] ?? '')==='ceremony_postpone') {
            $raw=$_POST['scheduled_at']??null;
            if (!is_string($raw) || strlen($raw)!==16) throw new DomainException('Bitte einen neuen Termin wählen.');
            RmdCeremonyProgram::manageDate($db,(int)($_POST['ceremony_id']??0),$acId,RmdSpotlightService::date($raw),true);
        } else RmdCommunityAwards::transaction($db, static function () use ($db, $query, $seasonIds, $leagueRows, $countries, $deliveryReady, $resultsReady, $acId, &$id) {
            $operation = $_POST['award_operation'] ?? '';
            $text = static function ($key, $maximum, $required = true) {
                $value = $_POST[$key] ?? '';
                if (!is_string($value)) throw new DomainException('Bitte gültige Angaben eingeben.');
                $value = trim($value);
                if (($required && $value === '') || mb_strlen($value) > $maximum) throw new DomainException('Bitte die Eingabelängen beachten.');
                return $value;
            };
            if ($operation === 'ceremony_profile' && RmdAwardCeremony::ready($db)) {
                $journalist = (int)($_POST['journalist_id'] ?? 0);
                if (!$query("SHOW TABLES LIKE 'media_journalist'")
                    || !$query('SELECT id FROM media_journalist WHERE id=? AND enabled=1',[$journalist])) {
                    throw new DomainException('Bitte einen aktiven Journalisten wählen.');
                }
                $weights = [];
                foreach (RmdCeremonySelection::WEIGHTS as $key=>$default) {
                    $weight = filter_var($_POST['jury_'.$key] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>70]]);
                    if ($weight === false) throw new DomainException('Jedes Jurygewicht muss zwischen 0 und 70 Prozent liegen.');
                    $weights[$key] = $weight;
                }
                if (array_sum($weights) !== 100) throw new DomainException('Die sieben Jurygewichte müssen zusammen 100 Prozent ergeben.');
                $json = RmdAwardCeremony::encode($weights);
                $query('INSERT INTO rmd_ceremony_juror VALUES (?,?) ON DUPLICATE KEY UPDATE weights=?',[$journalist,$json,$json]);
                return;
            }
            if ($operation === 'ceremony_policy' && RmdAwardCeremony::ready($db)) {
                RmdAwardCeremony::save($db,$_POST);
                return;
            }
            if ($operation === 'rating_policy') {
                RmdAwardRatings::save($db,$_POST);
                return;
            }
            if ($operation === 'policy' && RmdHybridAwards::ready($db)) {
                RmdHybridAwards::save($db,$_POST);
                return;
            }
            if ($operation === 'media_scope' && RmdHybridAwards::ready($db)) {
                $newsroom = (int)($_POST['newsroom'] ?? 0);
                $country = $text('media_country',40,false);
                $region = $text('media_region',40,false);
                $club = max(0,(int)($_POST['conflict_club'] ?? 0));
                if (($country !== '' && !in_array($country,$countries,true))
                    || !$query('SELECT id FROM media_newsroom WHERE id=?',[$newsroom])
                    || ($club && !$query('SELECT id FROM verein WHERE id=?',[$club]))) {
                    throw new DomainException('Bitte ein vorhandenes Medium, Land und gegebenenfalls einen Verein wählen.');
                }
                $query('INSERT INTO rmd_award_media_scope VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE country=?,region=?,conflict_club=?',
                    [$newsroom,$country,$region,$club,$country,$region,$club]);
                if ($country !== '' && $region !== '') {
                    $query('INSERT INTO rmd_award_country_region VALUES (?,?) ON DUPLICATE KEY UPDATE region=?',[$country,$region,$region]);
                }
                return;
            }
            if ($operation === 'country_region' && RmdHybridAwards::ready($db)) {
                $country = $text('league_country',40);
                $region = $text('league_region',40);
                if (!in_array($country,$countries,true)) throw new DomainException('Bitte ein vorhandenes Land wählen.');
                $query('INSERT INTO rmd_award_country_region VALUES (?,?) ON DUPLICATE KEY UPDATE region=?',[$country,$region,$region]);
                return;
            }
            if ($operation === 'create') {
                $title = $text('title', 120);
                $description = $text('description', 1000);
                $category = $text('category', 32);
                $seasonId = (int)($_POST['season_id'] ?? 0);
                $leagueId = (int)($_POST['league_id'] ?? 0);
                $country = $leagueId ? ($leagueRows[$leagueId]['land'] ?? '') : $text('country', 40, false);
                $audience = $text('audience', 12);
                $start = RmdSpotlightService::date($text('starts_at', 16));
                $end = RmdSpotlightService::date($text('ends_at', 16));
                $publish = RmdSpotlightService::date($text('publish_at', 16));
                if ($category === 'custom') {
                    $slug = $text('custom_category',25);
                    if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/D',$slug)) throw new DomainException('Bitte ein gültiges Kürzel für die eigene Kategorie eingeben.');
                    $category .= '_'.$slug;
                }
                if (RmdHybridAwards::ready($db) && RmdHybridAwards::settings($db)['enabled']) {
                    $audience = $leagueId ? 'league' : ($country !== '' ? 'country' : $audience);
                }
                if (isset(RmdRatedLeagueVoting::CATEGORIES[$category]) || (!isset(RmdCommunityAwards::CATEGORIES[$category]) && !str_starts_with($category,'custom_')) || !isset($seasonIds[$seasonId])
                    || ($leagueId && !isset($leagueRows[$leagueId]))
                    || ($country && !in_array($country, $countries, true))
                    || !in_array($audience, ['all','league','country'], true)
                    || ($audience === 'league' && !$leagueId) || ($audience === 'country' && !$country)
                    || $start <= time() || $end <= $start || $publish < $end) {
                    throw new DomainException('Bitte Saison, Teilnahmebereich und eine gültige zukünftige Terminfolge wählen.');
                }
                $query('INSERT INTO rmd_award_ballot (title,description,category,season_id,league_id,country,audience,
                    starts_at,ends_at,publish_at,allow_change,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$title,$description,$category,$seasonId,$leagueId,$country,$audience,$start,$end,$publish,isset($_POST['allow_change'])?1:0,$acId,time()]);
                $id = (int)$db->connection->insert_id;
                return;
            }
            $ballot = RmdCommunityAwards::ballot($db, $id, true);
            if (!$ballot || $ballot['released'] || time() >= $ballot['starts_at']) {
                throw new DomainException('Nur unveröffentlichte Entwürfe mit zukünftigem Start sind bearbeitbar.');
            }
            if ($operation === 'schedule') {
                $start = RmdSpotlightService::date($text('starts_at',16));
                $end = RmdSpotlightService::date($text('ends_at',16));
                $publish = RmdSpotlightService::date($text('publish_at',16));
                if ($start<=time() || $end<=$start || $publish<$end) throw new DomainException('Bitte eine gültige zukünftige Terminfolge wählen.');
                $query('UPDATE rmd_award_ballot SET starts_at=?,ends_at=?,publish_at=? WHERE id=?',[$start,$end,$publish,$id]);
            } elseif ($operation === 'delivery' && $deliveryReady) {
                $mode = $text('notice_mode',10);
                $hours = filter_var($_POST['reminder_hours'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>168]]);
                if (!isset(RmdOfficialNotice::MODES[$mode]) || $hours === false) throw new DomainException('Bitte einen Kanal und 0 bis 168 Stunden wählen.');
                $query('INSERT INTO rmd_award_delivery_rule (ballot_id,notice_mode,reminder_hours) VALUES (?,?,?)
                    ON DUPLICATE KEY UPDATE notice_mode=?,reminder_hours=?',[$id,$mode,$hours,$mode,$hours]);
            } elseif ($operation === 'prize' && $resultsReady) {
                $amount = filter_var($_POST['club_amount'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000000]]);
                if ($amount === false) throw new DomainException('Bitte ein Preisgeld zwischen 0 und 10.000.000 eingeben.');
                $query('INSERT INTO rmd_award_prize (ballot_id,club_amount) VALUES (?,?) ON DUPLICATE KEY UPDATE club_amount=?',[$id,$amount,$amount]);
            } elseif ($operation === 'suggest') {
                $from = RmdSpotlightService::date($text('stats_from',16));
                $until = RmdSpotlightService::date($text('stats_until',16));
                if (!$from || $until<=$from || $until>time()) throw new DomainException('Bitte einen bereits abgeschlossenen Auswertungszeitraum wählen.');
                if (!RmdCommunityAwards::suggestNominees($db,$ballot,$from,$until,6)) throw new DomainException('Keine weiteren passenden Nominierungen gefunden.');
            } elseif ($operation === 'nominate') {
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $clubId = (int)($_POST['club_id'] ?? 0);
                $reason = $text('reason', 500);
                $candidate = RmdCommunityAwards::nominee($db, $ballot, $subjectId, $clubId);
                if (!$candidate || !$candidate['name']) throw new DomainException('Kein passender Datensatz mit eindeutiger Zuständigkeit gefunden.');
                if ($query('SELECT id FROM rmd_award_candidate WHERE ballot_id=? AND subject_id=?', [$id,$subjectId])) {
                    throw new DomainException('Dieser Datensatz wurde bereits nominiert.');
                }
                RmdCommunityAwards::storeNominee($db,$id,$subjectId,$candidate,$reason);
            } elseif ($operation === 'remove') {
                $query('DELETE FROM rmd_award_candidate WHERE ballot_id=? AND id=?', [$id,(int)($_POST['candidate_id']??0)]);
            } elseif ($operation === 'release') {
                $count = (int)$query('SELECT COUNT(*) AS n FROM rmd_award_candidate WHERE ballot_id=?', [$id])[0]['n'];
                $rules = RmdHybridAwards::ready($db) ? RmdHybridAwards::settings($db) : null;
                if ($count < (($rules['enabled'] ?? 0) ? 1 : 2)) throw new DomainException('Für die Freigabe fehlen Nominierungen.');
                $prize = $resultsReady ? (int)($query('SELECT club_amount FROM rmd_award_prize WHERE ballot_id=?',[$id])[0]['club_amount']??0) : 0;
                if ($prize && $query("SELECT C.id FROM rmd_award_candidate C
                    LEFT JOIN rmd_award_nominee_club N ON N.candidate_id=C.id
                    LEFT JOIN verein V ON V.id=N.club_id AND V.status='1' AND V.is_reserve=0 AND V.nationalteam='0'
                    WHERE C.ballot_id=? AND (V.id IS NULL OR NOT EXISTS (
                        SELECT 1 FROM saison S WHERE S.season_cycle_id=? AND S.liga_id=N.league_id
                    )) LIMIT 1",[$id,(int)$ballot['season_id']])) {
                    throw new DomainException('Für ein Preisgeld benötigen alle Kandidaten einen aktiven Empfängerverein mit passender Liga-Saison. Ältere Nominierungen bitte neu erfassen.');
                }
                if ($rules['enabled'] ?? 0) {
                    [$from,$until] = RmdLeagueAwardScheduler::window($db,$ballot);
                    RmdHybridAwards::freeze($db,$ballot,$rules,$from,$until);
                }
                $query('UPDATE rmd_award_ballot SET released=1 WHERE id=?', [$id]);
            } else {
                throw new DomainException('Unbekannte Aktion.');
            }
        });
        echo '<p class="alert alert-success" role="status">Die Änderung wurde gespeichert.</p>';
    } catch (DomainException | InvalidArgumentException $e) {
        echo '<p class="alert alert-warning" role="alert">'.acEsc($e->getMessage()).'</p>';
    } catch (Throwable $e) {
        error_log('Community awards admin: '.$e->getMessage());
        echo '<p class="alert alert-danger" role="alert">Die Änderung konnte nicht gespeichert werden.</p>';
    }
}
$ballot = RmdCommunityAwards::ballot($db, $id);
$ballots = $query('SELECT id,title,starts_at,released FROM rmd_award_ballot ORDER BY id DESC LIMIT 100');
?>
<?php if (RmdAwardCeremony::ready($db)) require __DIR__.'/rmd-award-ceremonies.inc.php'; ?>
<?php if (RmdAwardCeremony::ready($db)) require __DIR__.'/rmd-award-rating.inc.php'; ?>
<?php if (RmdHybridAwards::ready($db)) require __DIR__.'/rmd-award-organization.inc.php'; ?>
<p>Abstimmungen für Trainer, Transfers und eigene Community-Awards vorbereiten.</p>
<p><a href="<?=acEsc($url)?>">Neuen Entwurf erstellen</a></p>
<ul>
<?php foreach ($ballots as $item): ?>
    <li><a href="<?=acEsc($url.'&id='.$item['id'])?>"><?=acEsc($item['title'])?></a> · <?= $item['released'] ? 'Freigegeben' : 'Entwurf'?> · <?=date('d.m.Y H:i',(int)$item['starts_at'])?></li>
<?php endforeach; ?>
</ul>
<?php if (!$ballot): ?>
<form method="post" action="<?=acEsc($url)?>" class="ac-settings-card">
    <?=acActionField($acCsrf)?>
    <h2>Neuer Award</h2>
    <div class="ac-settings-grid">
        <label>Titel<input name="title" maxlength="120" required></label>
        <label>Beschreibung<textarea name="description" maxlength="1000" required></textarea></label>
        <label>Kategorie<select name="category"><?php foreach (array_diff_key(RmdCommunityAwards::CATEGORIES,RmdRatedLeagueVoting::CATEGORIES) as $key=>$name): ?><option value="<?=acEsc($key)?>"><?=acEsc($name)?></option><?php endforeach; ?><option value="custom">Eigene Community-Kategorie</option></select></label>
        <label>Kürzel für eigene Kategorie<input name="custom_category" maxlength="25" pattern="[a-z0-9][a-z0-9_-]*"></label>
        <label>Saison<select name="season_id" required><option value="">Bitte auswählen</option><?php foreach ($seasons as $row): ?><option value="<?=(int)$row['id']?>"><?=acEsc($row['name'])?></option><?php endforeach; ?></select></label>
        <label>Liga<select name="league_id"><option value="0">Alle</option><?php foreach ($leagues as $row): ?><option value="<?=(int)$row['id']?>"><?=acEsc($row['land'].' · '.$row['name'])?></option><?php endforeach; ?></select></label>
        <label>Land für Awards ohne Liga<select name="country"><option value="">Alle</option><?php foreach ($countries as $country): ?><option><?=acEsc($country)?></option><?php endforeach; ?></select></label>
        <label>Stimmberechtigt<select name="audience"><option value="all">Alle aktiven Vereinsmanager</option><option value="country">Aktive Vereinsmanager des Landes</option><option value="league">Aktive Vereinsmanager der Liga</option></select></label>
        <label>Abstimmungsbeginn<input type="datetime-local" name="starts_at" required></label>
        <label>Abstimmungsende<input type="datetime-local" name="ends_at" required></label>
        <label>Ergebnisveröffentlichung<input type="datetime-local" name="publish_at" required></label>
        <label class="ac-checkbox"><input type="checkbox" name="allow_change"> Stimmänderung bis zum Ende erlauben</label>
    </div>
    <button class="btn btn-primary" name="award_operation" value="create">Entwurf speichern</button>
</form>
<?php else:
    $editable = !$ballot['released'] && time() < $ballot['starts_at'];
    $action = $url.'&id='.$id;
    if ($resultsReady && $ballot['released'] && time() >= max($ballot['ends_at'],$ballot['publish_at'])
        && !$query('SELECT ballot_id FROM rmd_award_closed WHERE ballot_id=?',[$id])): ?>
        <form method="post" action="<?=acEsc($action)?>">
            <?=acActionField($acCsrf)?>
            <button class="btn btn-primary" name="award_operation" value="settle">Abstimmung auswerten</button>
        </form>
    <?php endif;
    $coach = str_starts_with($ballot['category'], 'coach_');
    $delivery = $deliveryReady ? ($query('SELECT * FROM rmd_award_delivery_rule WHERE ballot_id=?',[$id])[0] ?? []) : [];
    $prize = $resultsReady ? (int)($query('SELECT club_amount FROM rmd_award_prize WHERE ballot_id=?',[$id])[0]['club_amount']??0) : 0;
?>
<section class="ac-settings-card">
    <h2><?=acEsc($ballot['title'])?></h2>
    <p><a href="?site=rmd-admin-notes&amp;target=award&amp;target_id=<?=$id?>">Interne Notizen zum Award</a></p>
    <p><?=acEsc($ballot['description'])?></p>
    <?php
    $snapshot=RmdHybridAwards::snapshot($db,$id);
    $counts=$query("SELECT COUNT(*) AS candidates,SUM(owner_id>0 OR other_owner_id>0) AS affiliations
        FROM rmd_award_candidate WHERE ballot_id=?",[$id])[0];
    $managerVotes=(int)$query('SELECT COUNT(*) AS n FROM rmd_award_vote WHERE ballot_id=?',[$id])[0]['n'];
    $slot=$snapshot ? ($query('SELECT deadline,responsible_id,status FROM rmd_award_schedule WHERE ballot_id=?',[$id])[0]??null) : null;
    $settled=$resultsReady && (bool)$query('SELECT ballot_id FROM rmd_award_closed WHERE ballot_id=?',[$id]);
    $public=$settled && $ballot['publish_at']<=time() && RmdAwardGala::revealed($db,$ballot,time());
    ?>
    <details class="ac-settings-card" open>
        <summary>Abstimmungs- und Veröffentlichungsstatus</summary>
        <ul>
            <li>Nominierungen im Stimmzettel: <?=(int)$counts['candidates']?> · mit zugeordnetem Interessenkonflikt: <?=(int)$counts['affiliations']?></li>
            <?php if ($snapshot): ?>
                <li>Stimmberechtigte Manager: <?=(int)$snapshot['electorate']?> · abgegeben: <?=$managerVotes?> · fehlend: <?=max(0,(int)$snapshot['electorate']-$managerVotes)?></li>
                <li>Journalisten-Stimmzettel: <?=(int)($snapshot['rules']['jury_count']??0)?>
                    <?php if (!empty($snapshot['rules']['jury_shortfall'])): ?> · <?= (int)$snapshot['rules']['jury_shortfall']?> Plätze ohne geeigneten Journalisten aus <?=acEsc($ballot['country'])?><?php endif; ?></li>
                <?php if (!empty($snapshot['rules']['ranked'])): ?>
                    <li>Manager-Stimmzettel nach der Gala: <?=empty($snapshot['rules']['publish_manager_ballots'])?'nur als Gesamtwertung':'namentlich'?></li>
                    <li>Sperrstichtag: Anlage der Nominierung. Erfasst werden die Manager des Saisonvereins, der bei Nominierung betreuende Verein und bei aktiver Leihe der verleihende Verein.</li>
                <?php endif; ?>
            <?php else: ?><li>Managerstimmen: <?=$managerVotes?>. Der Wählerkreis ist für diesen Stimmzettel noch nicht eingefroren.</li><?php endif; ?>
            <?php if ($slot): ?><li>Prüffrist: <?=date('d.m.Y H:i',(int)$slot['deadline'])?> · <?=empty($slot['responsible_id'])?'Automatische Zuständigkeit':'Liga-Zuständigkeit'?> · <?=acEsc($slot['status'])?></li><?php endif; ?>
            <li>Wahlfenster: <?=date('d.m.Y H:i',(int)$ballot['starts_at'])?> bis <?=date('d.m.Y H:i',(int)$ballot['ends_at'])?></li>
            <li>Berechnung: <?=$settled?'gespeichert':'ausstehend'?> · Veröffentlichung: <?=$public?'freigegeben':'gesperrt'?></li>
            <?php if (!$counts['candidates']): ?><li>Keine freigabefähigen Nominierungen vorhanden.</li><?php endif; ?>
        </ul>
    </details>
    <?php if ($prize): ?><p>Preisgeld je Gewinnerverein: <?=number_format($prize,0,',','.')?> <?=acEsc(getConfig('game_currency','€'))?></p><?php endif; ?>
    <h3>Nominierungen</h3>
    <ul>
    <?php foreach (RmdCommunityAwards::candidates($db,$ballot,time()) as $candidate): ?>
        <li><?=acEsc($candidate['name_snapshot'].' · '.$candidate['details_snapshot'])?>
        <?php if ($editable): ?>
            <form method="post" action="<?=acEsc($action)?>">
                <?=acActionField($acCsrf)?><input type="hidden" name="candidate_id" value="<?=(int)$candidate['id']?>">
                <button class="btn btn-secondary" name="award_operation" value="remove">Nominierung entfernen</button>
            </form>
        <?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($editable): ?>
    <?php if ($resultsReady): ?>
    <details><summary>Preisgeld</summary>
        <form method="post" action="<?=acEsc($action)?>">
            <?=acActionField($acCsrf)?>
            <p>Der bei der Nominierung erfasste Verein erhält die Prämie. Bei Transfers ist das der aufnehmende Verein. Bei Gleichstand erhält jeder Gewinnerverein eine Buchung.</p>
            <label>Betrag je Gewinnerverein (0 für keine Auszahlung)
                <input type="number" min="0" max="10000000" name="club_amount" value="<?=$prize?>" required>
            </label>
            <button class="btn btn-primary" name="award_operation" value="prize">Preisgeld speichern</button>
        </form>
    </details>
    <?php endif; ?>
    <details>
        <summary>Abstimmungszeitraum ändern</summary>
        <form method="post" action="<?=acEsc($action)?>">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Beginn<input name="starts_at" type="datetime-local" value="<?=date('Y-m-d\TH:i',$ballot['starts_at'])?>" required></label>
                <label>Ende<input name="ends_at" type="datetime-local" value="<?=date('Y-m-d\TH:i',$ballot['ends_at'])?>" required></label>
                <label>Veröffentlichung<input name="publish_at" type="datetime-local" value="<?=date('Y-m-d\TH:i',$ballot['publish_at'])?>" required></label>
            </div>
            <button class="btn btn-primary" name="award_operation" value="schedule">Termine speichern</button>
        </form>
    </details>
    <?php if ($deliveryReady): ?>
    <details>
        <summary>Automatische Benachrichtigungen</summary>
        <form method="post" action="<?=acEsc($action)?>">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Kanal<select name="notice_mode"><?php foreach (RmdOfficialNotice::MODES as $mode=>$label): ?><option value="<?=acEsc($mode)?>"<?=($delivery['notice_mode']??'none')===$mode?' selected':''?>><?=acEsc($label)?></option><?php endforeach; ?></select></label>
                <label>Erinnerung Stunden vor Ende (0 schaltet sie aus)<input name="reminder_hours" type="number" min="0" max="168" value="<?=(int)($delivery['reminder_hours']??24)?>" required></label>
            </div>
            <button class="btn btn-primary" name="award_operation" value="delivery">Benachrichtigungen speichern</button>
        </form>
    </details>
    <?php endif; ?>
    <details>
        <summary>Kandidaten aus Statistiken nominieren</summary>
        <p><?=$coach?'Nach Ligapunkten aus den tatsächlich betreuten Spielen.':'Nach Betrag bereits ausgeführter Transfers.'?> Der Entwurf wird auf bis zu sechs Kandidaten ergänzt.</p>
        <form method="post" action="<?=acEsc($action)?>">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Auswertungsbeginn<input name="stats_from" type="datetime-local" required></label>
                <label>Auswertungsende (exklusiv)<input name="stats_until" type="datetime-local" required></label>
            </div>
            <button class="btn btn-secondary" name="award_operation" value="suggest">Nominierungen aus Statistik übernehmen</button>
        </form>
    </details>
    <form method="post" action="<?=acEsc($action)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <label><?=$coach?'Manager-ID':'Transfer-ID'?><input type="number" min="1" name="subject_id" required></label>
            <?php if ($coach): ?><label>Vereins-ID des nominierten Managers<input type="number" min="1" name="club_id" required></label><?php endif; ?>
            <label>Nominierungsbegründung<textarea name="reason" maxlength="500" required></textarea></label>
        </div>
        <button class="btn btn-secondary" name="award_operation" value="nominate">Nominieren</button>
    </form>
    <form method="post" action="<?=acEsc($action)?>">
        <?=acActionField($acCsrf)?>
        <p>Nach der Freigabe erscheinen der Award und seine Termine im Websoccer. Die Nominierungen sind ab der Freigabe festgeschrieben.</p>
        <button class="btn btn-primary" name="award_operation" value="release">Abstimmung freigeben</button>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>
