<?php
if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdImportReviews.class.php';
echo '<h1>Import-Team · Vereinsfreigaben</h1>';
if (!RmdImportReviews::ready($db)) {
    echo '<p><a href="?site=database-migrations#rmd-migrations">Migration 202612020006 einrichten</a></p>';
    return;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $token = $_POST['admincenter_csrf'] ?? null;
    if (!empty($admin['r_demo']) || !is_string($token) || !hash_equals($acCsrf,$token)) {
        http_response_code(403);
        return;
    }
    try {
        $action = $_POST['review'] ?? '';
        $feedback = $_POST['feedback'] ?? '';
        $task = (int)($_POST['task_id']??0);
        if ($action==='pay') {
            RmdImportReviews::payPending($website,$db,$task,(int)($_POST['reward_club_id']??0));
        } else {
            if (!is_string($feedback) || !in_array($action,['approve','return'],true)) throw new DomainException('Bitte eine Entscheidung auswählen.');
            $amount = $action==='approve' ? filter_var($_POST['reward_amount']??null,FILTER_VALIDATE_INT) : RmdImportReviews::REWARD;
            if ($amount===false) throw new DomainException('Bitte einen gültigen Prämienbetrag eingeben.');
            RmdImportReviews::review($website,$db,$task,$acId,$action==='approve',$feedback,$amount);
        }
        echo '<p class="alert alert-success" role="status">Die Entscheidung wurde gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('Import-Team: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Entscheidung konnte nicht gespeichert werden.</p>';
    }
}
$rows = RmdSpotlightService::query($db,"SELECT R.*,T.title,V.name AS club,W.name AS reward_club,U.nick,S.name AS season
    FROM rmd_import_review R JOIN rmd_team_task T ON T.id=R.task_id
    JOIN rmd_team_assignment A ON A.id=T.assignment_id LEFT JOIN user U ON U.id=A.user_id
    LEFT JOIN verein V ON V.id=R.club_id LEFT JOIN verein W ON W.id=R.reward_club_id
    LEFT JOIN saison S ON S.id=R.season_id ORDER BY (R.status='submitted') DESC,R.submitted_at DESC,T.id DESC LIMIT 100");
$labels = ['assigned'=>'Zugewiesen','submitted'=>'In Prüfung','returned'=>'Zurückgegeben','approved'=>'Freigegeben'];
?>
<section class="ac-settings-card">
    <p><a href="?site=manage&amp;entity=user">Importauftrag in der Benutzerverwaltung zuweisen</a> ·
        <a href="?site=import-governance">Importläufe und Zuordnungen prüfen</a></p>
    <?php if (!$rows): ?><p>Es liegen keine Vereinsimporte zur Freigabe vor.</p><?php endif; ?>
    <?php foreach ($rows as $item): ?>
    <article class="ac-module-card">
        <h2><?=acEsc($item['title'])?></h2>
        <p><?=acEsc($item['club']??'#'.$item['club_id'])?> · <?=acEsc($item['season']??'')?> · <?=acEsc($labels[$item['status']]??$item['status'])?></p>
        <p>Helfer <?=acEsc($item['nick']??'Ehemaliges Konto')?> · Prämienverein <?=acEsc($item['reward_club']??'Noch offen')?></p>
        <?php if ($item['report']): ?><p><?=nl2br(acEsc($item['report']))?></p><?php endif; ?>
        <?php if ($item['feedback']): ?><p><?=nl2br(acEsc($item['feedback']))?></p><?php endif; ?>
        <?php if ($item['status']==='submitted' && empty($admin['r_demo'])): ?>
        <?php $qualityIssues = RmdImportReviews::qualityIssues($db,(int)$item['club_id']); ?>
        <?php if ($qualityIssues): ?>
            <h3>Vor Freigabe beheben</h3>
            <ul><?php foreach ($qualityIssues as $issue): ?><li><?=acEsc($issue)?></li><?php endforeach; ?></ul>
        <?php else: ?><p>Stammdaten- und Kaderprüfung bestanden.</p><?php endif; ?>
        <form method="post" action="?site=rmd-import-reviews">
            <?=acActionField($acCsrf)?>
            <input type="hidden" name="task_id" value="<?=(int)$item['task_id']?>">
            <label>Prüfvermerk oder Rückgabegrund<textarea name="feedback" maxlength="2000"></textarea></label>
            <label>Prämie<input type="number" min="1" max="10000000" name="reward_amount" value="<?=RmdImportReviews::REWARD?>" required></label>
            <button type="submit" class="btn btn-primary" name="review" value="approve"<?=$qualityIssues?' disabled':''?>>Vereinsimport freigeben</button>
            <button type="submit" class="btn btn-secondary" name="review" value="return">Zurückgeben</button>
        </form>
        <?php endif; ?>
        <?php if ($item['status']==='approved'): ?>
            <p>Prämie <?=number_format((int)$item['reward_amount'],0,',','.')?> <?=acEsc(getConfig('game_currency','€'))?> · <?=$item['paid_at']?'Ausgezahlt':'Offen'?></p>
            <?php if (!$item['paid_at'] && empty($admin['r_demo'])): ?>
                <form method="post" action="?site=rmd-import-reviews">
                    <?=acActionField($acCsrf)?><input type="hidden" name="task_id" value="<?=(int)$item['task_id']?>">
                    <label>Eigener Verein des Helfers<input type="number" name="reward_club_id" min="1" required></label>
                    <button class="btn btn-primary" name="review" value="pay">Offene Prämie auszahlen</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
</section>
