<?php
if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdTeamReviews.class.php';
require_once BASE_FOLDER.'/classes/services/RmdEditorial.class.php';
echo '<h1>TeamCenter-Prüfverfahren</h1>';
if (!RmdTeamReviews::ready($db)) {
    echo '<p><a href="?site=database-migrations#rmd-migrations">Migration 202612020007 einrichten</a></p>';
    return;
}
$kind = $_GET['kind'] ?? '';
if (!is_string($kind) || !isset(RmdTeamReviews::KINDS[$kind])) $kind='transfer';
$id = max(0,(int)($_GET['id']??0));
$url = '?site=rmd-team-reviews&kind='.$kind;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        return;
    }
    try {
        $action = $_POST['review_action'] ?? '';
        $reason = $_POST['reason'] ?? '';
        if (!is_string($reason)) throw new DomainException('Bitte einen gültigen Text eingeben.');
        if ($action==='create') {
            $title = $_POST['title'] ?? '';
            if (!is_string($title)) throw new DomainException('Bitte einen gültigen Titel eingeben.');
            RmdTeamReviews::create($db,$kind,(int)($_POST['record_id']??0),$title,$reason,
                RmdSpotlightService::date($_POST['closes_at']??''),(int)($_POST['quorum']??0),$acId);
            $id = (int)$db->connection->insert_id;
        } elseif ($kind==='editorial' && $id && $action==='publish') {
            RmdEditorial::publish($db,$id);
        } elseif ($kind==='editorial' && $id && $action==='return') {
            RmdEditorial::returnForRevision($db,$id,$acId,RmdSpotlightService::date($_POST['closes_at']??''),$reason);
        } elseif ($id && $action==='members') {
            RmdTeamReviews::setMembers($db,$id,$kind,(array)($_POST['member_ids']??[]),$acId);
        } elseif (in_array($action,['finalize','escalate'],true) && $id) {
            RmdTeamReviews::finalize($db,$id,$acId,$reason,$action==='escalate');
        } else {
            throw new DomainException('Unbekannte Aktion.');
        }
        echo '<p class="alert alert-success" role="status">Die Änderung wurde gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('TeamCenter review: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Änderung konnte nicht gespeichert werden.</p>';
    }
}
$query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
$rows = $query("SELECT R.*,L.name AS league FROM rmd_team_review R LEFT JOIN liga L ON L.id=R.league_id
    WHERE R.review_kind=? ORDER BY (R.state='open') DESC,R.closes_at,R.id DESC LIMIT 100",[$kind]);
$selected = $id ? ($query('SELECT * FROM rmd_team_review WHERE id=? AND review_kind=?',[$id,$kind])[0]??null) : null;
$choices = RmdTeamReviews::KINDS[$kind][2]+['escalate'=>'An die Projektleitung eskaliert'];
$links = ['transfer'=>'?site=transfer-negotiation-admin','court'=>'?site=sportcourt&show=detail&case_id=','editorial'=>'?site=manage&entity=match&show=edit&id='];
?>
<section class="ac-settings-card">
    <nav aria-label="Prüfbereiche"><?php foreach (RmdTeamReviews::KINDS as $key=>$info): ?>
        <a class="btn btn-secondary" href="?site=rmd-team-reviews&amp;kind=<?=acEsc($key)?>"<?=$kind===$key?' aria-current="page"':''?>><?=acEsc($info[0])?></a>
    <?php endforeach; ?></nav>
    <?php if (!$rows): ?><p>Für diesen Bereich gibt es noch keine Prüfverfahren.</p><?php endif; ?>
    <ul><?php foreach ($rows as $item): ?>
        <li><a href="<?=acEsc($url.'&id='.$item['id'])?>"><?=acEsc($item['title'])?></a> · <?=acEsc($item['league'])?>
            · <?=$item['state']==='open'?'Offen':acEsc($choices[$item['decision']]??'Abgeschlossen')?></li>
    <?php endforeach; ?></ul>
</section>
<?php if ($selected):
    $votes = $query('SELECT V.*,U.nick FROM rmd_team_review_vote V LEFT JOIN user U ON U.id=V.user_id WHERE V.review_id=? ORDER BY V.submitted_at,V.user_id',[$id]);
    $members = RmdTeamReviews::members($db,$selected);
    $article = $kind==='editorial' && RmdEditorial::ready($db) ? ($query('SELECT * FROM rmd_editorial_submission WHERE review_id=?',[$id])[0]??null) : null;
    $targetUrl = $links[$kind].($kind==='transfer'?'':$selected['record_id']);
?>
<section class="ac-settings-card">
    <h2><?=acEsc($selected['title'])?></h2>
    <p><a href="<?=acEsc($targetUrl)?>">Originaldatensatz #<?=(int)$selected['record_id']?> öffnen</a></p>
    <p><?=nl2br(acEsc($selected['brief']))?></p>
    <?php if ($article): ?>
        <h3><?=acEsc($article['title'])?></h3>
        <p><?=nl2br(acEsc($article['article']))?></p>
        <?php if ($article['news_id']): ?><p>Veröffentlicht · Ligabeitrag #<?=(int)$article['news_id']?></p><?php endif; ?>
    <?php endif; ?>
    <p>Frist <?=date('d.m.Y H:i',$selected['closes_at'])?> · Mindeststimmen <?=(int)$selected['quorum']?></p>
    <?php if ($members && $selected['state']==='open' && !$votes && empty($admin['r_demo'])): ?>
        <form method="post" action="<?=acEsc($url.'&id='.$id)?>">
            <?=acActionField($acCsrf)?>
            <fieldset><legend>Zuständige Mitglieder</legend>
                <p>Eine leere Auswahl öffnet den Fall für alle berechtigten Mitglieder in diesem Zuständigkeitsbereich.</p>
                <?php foreach ($members as $member): ?>
                    <label><input type="checkbox" name="member_ids[]" value="<?=(int)$member['id']?>"<?=$member['assigned']?' checked':''?>> <?=acEsc($member['nick'])?></label>
                <?php endforeach; ?>
            </fieldset>
            <button class="btn btn-secondary" name="review_action" value="members">Zuweisung speichern</button>
        </form>
    <?php elseif (array_filter($members,static fn($member)=>$member['assigned'])): ?>
        <p>Zuständig · <?=acEsc(implode(', ',array_column(array_filter($members,static fn($member)=>$member['assigned']),'nick')))?></p>
    <?php endif; ?>
    <?php if ($votes): ?><ul><?php foreach ($votes as $vote): ?>
        <li><?=acEsc($vote['nick']??'#'.$vote['user_id'])?> · <?=acEsc($choices[$vote['choice']]??'')?> · <?=acEsc($vote['reason'])?></li>
    <?php endforeach; ?></ul><?php endif; ?>
    <?php if ($selected['state']==='closed'): ?>
        <p><strong><?=acEsc($choices[$selected['decision']]??'Abgeschlossen')?></strong> · <?=nl2br(acEsc($selected['rationale']))?></p>
        <?php if ($article && $article['state']==='submitted' && empty($admin['r_demo'])): ?>
            <?php if ($selected['decision']==='approve'): ?>
            <form method="post" action="<?=acEsc($url.'&id='.$id)?>"><?=acActionField($acCsrf)?>
                <button class="btn btn-primary" name="review_action" value="publish">In den Liganews veröffentlichen</button>
            </form>
            <?php elseif ($selected['decision']==='revise'): ?>
            <form method="post" action="<?=acEsc($url.'&id='.$id)?>"><?=acActionField($acCsrf)?>
                <label>Neue Frist<input type="datetime-local" name="closes_at" required></label>
                <label>Rückmeldung<textarea name="reason" maxlength="2000" required></textarea></label>
                <button class="btn btn-primary" name="review_action" value="return">Zur Überarbeitung zurückgeben</button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif (empty($admin['r_demo'])): ?>
        <form method="post" action="<?=acEsc($url.'&id='.$id)?>">
            <?=acActionField($acCsrf)?>
            <label>Entscheidungsbegründung<textarea required name="reason" maxlength="4000"></textarea></label>
            <?php if ($selected['closes_at']<=time()): ?><button class="btn btn-primary" name="review_action" value="finalize">Mehrheitsentscheidung protokollieren</button><?php endif; ?>
            <button class="btn btn-secondary" name="review_action" value="escalate">An Projektleitung eskalieren</button>
        </form>
    <?php endif; ?>
</section>
<?php elseif (empty($admin['r_demo'])): ?>
<section class="ac-settings-card">
    <h2>Prüfverfahren eröffnen</h2>
    <form method="post" action="<?=acEsc($url)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <label>Datensatz-ID<input type="number" min="1" name="record_id" value="<?=max(0,(int)($_GET['record']??0))?:''?>" required></label>
            <label>Titel<input name="title" maxlength="180" required></label>
            <label>Abstimmungsfrist<input name="closes_at" type="datetime-local" required></label>
            <label>Mindeststimmen<input name="quorum" type="number" min="1" max="50" value="1" required></label>
            <label>Interner Prüfauftrag<textarea name="reason" maxlength="15000" required></textarea></label>
        </div>
        <button class="btn btn-primary" name="review_action" value="create">Verfahren eröffnen</button>
    </form>
</section>
<?php endif; ?>
