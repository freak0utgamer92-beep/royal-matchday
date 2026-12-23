<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdTeamCenter.class.php';
require_once BASE_FOLDER.'/classes/services/RmdCommunityAwards.class.php';
require_once BASE_FOLDER.'/classes/services/RmdImportReviews.class.php';
if (!RmdTeamCenter::ready($db)) {
    echo '<p>Projektmigration 202612020002 erforderlich.</p>';
    return;
}
$inline = ($entity ?? '') === 'users' && isset($row['id']);
$managerId = $inline ? (int)$row['id'] : (int)($_GET['user_id'] ?? 0);
$query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
if (!$inline && !$managerId) {
    $nick=is_string($_GET['nick']??null)?trim($_GET['nick']):'';
    $users=$query("SELECT id,nick,status FROM user WHERE ?='' OR LOCATE(?,nick)>0
        ORDER BY status='1' DESC,nick,id LIMIT 50",[$nick,$nick]);
    ?>
    <h1>Ränge und TeamCenter-Rollen</h1>
    <section class="ac-settings-card">
        <form method="get" action="index.php" class="ac-settings-grid">
            <input type="hidden" name="site" value="rmd-team-roles">
            <label>Benutzername<input name="nick" value="<?=acEsc($nick)?>"></label>
            <button type="submit" class="btn btn-secondary">Benutzer suchen</button>
        </form>
        <ul><?php foreach ($users as $account): ?>
            <li><a href="?site=rmd-team-roles&amp;user_id=<?=(int)$account['id']?>"><?=acEsc($account['nick']?:'#'.$account['id'])?></a>
                · #<?=(int)$account['id']?></li>
        <?php endforeach; ?></ul>
        <?php if (!$users): ?><p>Keine passenden Benutzer gefunden.</p><?php endif; ?>
    </section>
    <?php
    return;
}
$manager = $query('SELECT id,nick FROM user WHERE id=?',[$managerId])[0] ?? null;
if (!$manager) {
    http_response_code(404);
    return;
}
$url = 'index.php?site=rmd-team-roles&user_id='.$managerId;
$ingameRankReady = RmdIngameAdmin::ready($db);
$roleLeagues = $query('SELECT id,name,land FROM liga WHERE is_reserve=0 ORDER BY land,name');
$leagueById = array_column($roleLeagues,null,'id');
$roleCountries = array_unique(array_filter(array_column($roleLeagues,'land')));
$importReady = RmdImportReviews::ready($db);

if (!$inline && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['admincenter_csrf'] ?? null;
    if (!empty($admin['r_demo']) || !is_string($csrf) || !hash_equals($acCsrf,$csrf)) {
        http_response_code(403);
        return;
    }
    try {
        $operation = $_POST['operation'] ?? '';
        if ($ingameRankReady && in_array($operation, ['grant_ingame_admin','revoke_ingame_admin'], true)) {
            RmdIngameAdmin::setRank($db, $managerId, $acId, $operation === 'grant_ingame_admin');
        } else {
            RmdCommunityAwards::transaction($db,static function() use ($db,$query,$managerId,$acId,$leagueById,$roleCountries,$importReady,$operation) {
                $now = time();
                if (!$query('SELECT id FROM user WHERE id=? FOR UPDATE',[$managerId])) throw new DomainException('Benutzer nicht gefunden.');
                $roleId = (string)($_POST['team_role'] ?? '');
                $leagueId = (int)($_POST['league_id'] ?? 0);
                $country = trim((string)($_POST['country'] ?? ''));
                if ($operation === 'assign') {
                    if (!isset(RmdTeamCenter::ROLES[$roleId]) || ($leagueId && !isset($leagueById[$leagueId]))
                        || ($country !== '' && !in_array($country,$roleCountries,true))
                        || ($roleId === 'league_editor' && !$leagueId)) throw new DomainException('Bitte Rolle und gültige Zuständigkeit wählen.');
                    $country = $leagueId ? $leagueById[$leagueId]['land'] : $country;
                    $start = empty($_POST['starts_at']) ? $now : RmdSpotlightService::date($_POST['starts_at']);
                    $end = empty($_POST['ends_at']) ? 0 : RmdSpotlightService::date($_POST['ends_at']);
                    $substitute = isset($_POST['is_substitute']) ? 1 : 0;
                    if (!$start || (!empty($_POST['ends_at']) && !$end) || ($end && $end<=max($now,$start))
                        || ($substitute && !$end)) throw new DomainException('Bitte einen gültigen Zeitraum wählen. Vertretungen benötigen ein Enddatum.');
                    if ($query('SELECT id FROM rmd_team_assignment WHERE user_id=? AND team_role=? AND league_id=? AND country=?
                        AND revoked_at=0 AND (ends_at=0 OR ends_at>?) AND (?=0 OR starts_at<?)',
                        [$managerId,$roleId,$leagueId,$country,$start,$end,$end])) throw new DomainException('Eine überlappende Zuweisung ist bereits vorhanden.');
                    $query('INSERT INTO rmd_team_assignment (user_id,team_role,league_id,country,starts_at,ends_at,created_by,is_substitute)
                        VALUES (?,?,?,?,?,?,?,?)',[$managerId,$roleId,$leagueId,$country,$start,$end,$acId,$substitute]);
                    RmdTeamCenter::audit($db,$managerId,$acId,'assigned',[
                        'role'=>$roleId,'league'=>$leagueId,'country'=>$country,'start'=>$start,'end'=>$end,'substitute'=>(bool)$substitute]);
                    $scope = $leagueById[$leagueId]['name'] ?? ($country ?: 'Spielwelt');
                    $role = RmdTeamCenter::ROLES[$roleId];
                    RmdOfficialNotice::send($db,$managerId,'both','Deine Rolle bei Royal Matchday',
                        $role[0].' · '.$scope."\n".$role[1]."\nGültig ab ".date('d.m.Y H:i',$start)
                        .($end ? ' bis '.date('d.m.Y H:i',$end) : ' auf unbestimmte Zeit').".\nAnsprechpartner: Projektleitung.",'team-center','',true);
                    return;
                }
                $assignmentId = (int)($_POST['assignment_id'] ?? 0);
                $assignment = $query('SELECT * FROM rmd_team_assignment WHERE id=? AND user_id=? AND revoked_at=0 FOR UPDATE',
                    [$assignmentId,$managerId])[0] ?? null;
                if (!$assignment) throw new DomainException('Zuweisung nicht gefunden.');
                if ($operation === 'revoke') {
                    $query('UPDATE rmd_team_assignment SET revoked_at=? WHERE id=?',[$now,$assignmentId]);
                    RmdTeamCenter::audit($db,$managerId,$acId,'revoked',['assignment'=>$assignmentId,'role'=>$assignment['team_role']]);
                    $role = RmdTeamCenter::ROLES[$assignment['team_role']][0];
                    RmdOfficialNotice::send($db,$managerId,'both','Deine TeamCenter-Zuweisung',
                        'Deine Zuweisung als '.$role.' wurde beendet. Ansprechpartner: Projektleitung.','messages','',true);
                    return;
                }
                if ($operation !== 'task') throw new DomainException('Unbekannte Aktion.');
                $title = trim((string)($_POST['task_title'] ?? ''));
                $description = trim((string)($_POST['task_description'] ?? ''));
                $due = empty($_POST['due_at']) ? 0 : RmdSpotlightService::date($_POST['due_at']);
                if ($title === '' || mb_strlen($title)>120 || mb_strlen($description)>2000
                    || (!empty($_POST['due_at']) && $due<=$now) || ($assignment['ends_at'] && $assignment['ends_at']<=max($now,$due)))
                    throw new DomainException('Bitte Titel und eine Frist innerhalb der Zuweisung angeben.');
                $query('INSERT INTO rmd_team_task (assignment_id,title,description,due_at,created_by,created_at)
                    VALUES (?,?,?,?,?,?)',[$assignmentId,$title,$description,$due,$acId,$now]);
                $club = (int)($_POST['import_club_id']??0);
                $rewardClub = (int)($_POST['reward_club_id']??0);
                if ($club || $rewardClub) {
                    if (!$importReady || $club<1 || $rewardClub<0) throw new DomainException('Bitte den Importverein angeben.');
                    RmdImportReviews::attach($db,(int)$db->connection->insert_id,$assignment,$club,$rewardClub);
                }
                RmdOfficialNotice::send($db,$managerId,'both','Neue TeamCenter-Aufgabe',$title,'team-center');
            });
        }
        echo '<p class="alert alert-success" role="status">Die Änderung wurde gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('TeamCenter administration: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Änderung konnte nicht gespeichert werden.</p>';
    }
}
$assignments = $query('SELECT A.*,L.name AS league FROM rmd_team_assignment A LEFT JOIN liga L ON L.id=A.league_id
    WHERE A.user_id=? ORDER BY A.id DESC',[$managerId]);
$history = $query('SELECT * FROM rmd_team_audit WHERE user_id=? ORDER BY id DESC LIMIT 20',[$managerId]);
?>
<?php if (!$inline): ?><h1><?=acEsc($manager['nick'])?></h1>
<p><a href="?site=rmd-team-roles">Benutzer auswählen</a> · <a href="?site=manage&amp;entity=users&amp;show=edit&amp;id=<?=$managerId?>">Benutzer bearbeiten</a></p><?php endif; ?>
<section class="ac-settings-card" id="teamcenter-rollen">
    <h2>Adminrang im Spiel</h2>
    <?php if (!$ingameRankReady): ?>
        <p>Für die Rangvergabe zuerst <a href="?site=database-migrations">Migration 202612180006</a> anwenden.</p>
    <?php else: $hasIngameAdmin = RmdIngameAdmin::hasRank($db, $managerId); ?>
        <p><?= $hasIngameAdmin ? 'Administrator im Spiel' : 'Kein Adminrang im Spiel' ?></p>
        <p>Dieser Rang gilt im Spiel. Zugang und Rechte im AdminCenter werden unter „Administration &amp; Berechtigungen“ verwaltet.</p>
        <p>Für die automatische Zuordnung eines gleichnamigen Kontos zuerst im AdminCenter anmelden und anschließend das Spiel im selben Browser öffnen.</p>
        <?php if (empty($admin['r_demo'])): ?>
            <form method="post" action="<?=acEsc($url)?>">
                <?=acActionField($acCsrf)?>
                <button class="btn btn-<?= $hasIngameAdmin ? 'secondary' : 'primary' ?>" name="operation"
                        value="<?= $hasIngameAdmin ? 'revoke_ingame_admin' : 'grant_ingame_admin' ?>">
                    <?= $hasIngameAdmin ? 'Adminrang entziehen' : 'Adminrang vergeben' ?>
                </button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<section class="ac-settings-card">
    <h2>Interne Rollen &amp; Zuständigkeiten</h2>
    <?php if (!$assignments): ?><p>Für dieses Konto liegen keine Zuweisungen vor.</p><?php endif; ?>
    <?php foreach ($assignments as $assignment): ?>
        <article class="ac-module-card">
            <h3><?=acEsc(RmdTeamCenter::ROLES[$assignment['team_role']][0])?></h3>
            <p><?=acEsc($assignment['league'] ?: ($assignment['country'] ?: 'Spielwelt'))?>
                <?=!empty($assignment['is_substitute']) ? ' · Vertretung' : ''?> · ab <?=date('d.m.Y H:i',$assignment['starts_at'])?>
                <?=!empty($assignment['ends_at']) ? ' · bis '.date('d.m.Y H:i',$assignment['ends_at']) : ''?>
                <?=!empty($assignment['revoked_at']) ? ' · Beendet' : ''?></p>
            <?php if (!$assignment['revoked_at'] && (!$assignment['ends_at'] || $assignment['ends_at']>time())): ?>
                <form method="post" action="<?=acEsc($url)?>">
                    <?=acActionField($acCsrf)?><input type="hidden" name="assignment_id" value="<?=(int)$assignment['id']?>">
                    <button class="btn btn-secondary" name="operation" value="revoke">Zuweisung entziehen</button>
                </form>
                <details><summary>Aufgabe zuweisen</summary>
                    <form method="post" action="<?=acEsc($url)?>">
                        <?=acActionField($acCsrf)?><input type="hidden" name="assignment_id" value="<?=(int)$assignment['id']?>">
                        <div class="ac-settings-grid">
                            <label>Titel<input name="task_title" maxlength="120" required></label>
                            <label>Frist<input type="datetime-local" name="due_at"></label>
                            <label>Beschreibung<textarea name="task_description" maxlength="2000"></textarea></label>
                            <?php if ($importReady && $assignment['team_role']==='import_helper'): ?>
                                <label>Importverein-ID (optional)<input name="import_club_id" min="1" type="number"></label>
                                <label>Prämienverein-ID (falls bereits vorhanden)<input name="reward_club_id" min="1" type="number"></label>
                            <?php endif; ?>
                        </div>
                        <button class="btn btn-primary" name="operation" value="task">Aufgabe speichern</button>
                    </form>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <form method="post" action="<?=acEsc($url)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <label>Rolle<select name="team_role"><?php foreach (RmdTeamCenter::ROLES as $key=>$role): ?><option value="<?=acEsc($key)?>"><?=acEsc($role[0])?></option><?php endforeach; ?></select></label>
            <label>Liga<select name="league_id"><option value="0">Alle im Geltungsbereich</option><?php foreach ($roleLeagues as $league): ?><option value="<?=(int)$league['id']?>"><?=acEsc($league['name'].' · '.$league['land'])?></option><?php endforeach; ?></select></label>
            <label>Land<select name="country"><option value="">Alle</option><?php foreach ($roleCountries as $country): ?><option><?=acEsc($country)?></option><?php endforeach; ?></select></label>
            <label>Gültig ab<input name="starts_at" type="datetime-local"></label>
            <label>Gültig bis<input name="ends_at" type="datetime-local"></label>
            <label><input name="is_substitute" type="checkbox"> Befristete Vertretung</label>
        </div>
        <button class="btn btn-primary" name="operation" value="assign">Rolle zuweisen</button>
    </form>
    <?php if ($history): ?><details><summary>Verlauf der Rollenänderungen</summary><ul>
        <?php foreach ($history as $event): $meta = json_decode($event['details'],true); ?>
            <li><?=date('d.m.Y H:i',$event['created_at'])?> · <?=acEsc(RmdTeamCenter::ROLES[$meta['role'] ?? ''][0] ?? '')?>
                · <?=acEsc(['assigned'=>'Zugewiesen','revoked'=>'Entzogen','award_nomination'=>'Award-Nominierung',
                    'ingame_admin_granted'=>'Adminrang vergeben','ingame_admin_revoked'=>'Adminrang entzogen'][$event['event']]??$event['event'])?>
                · <?=$event['event']==='award_nomination'?'Manager-ID':'Administrator-ID'?> <?=(int)$event['actor_id']?></li>
        <?php endforeach; ?>
    </ul></details><?php endif; ?>
</section>
