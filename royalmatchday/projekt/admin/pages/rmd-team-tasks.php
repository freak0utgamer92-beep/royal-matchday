<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdTeamCenter.class.php';
echo '<h1>Aufgaben-Zentrale</h1>';
if (!RmdTeamCenter::ready($db)) {
    echo '<p>Projektmigration 202612020002 erforderlich.</p>';
    return;
}
$filters = ['open'=>'Offen','late'=>'Überfällig','done'=>'Erledigt','inactive'=>'Zuweisung beendet'];
$request = $_GET['status'] ?? '';
$filter = is_string($request) && isset($filters[$request]) ? $request : 'open';
$now = time();
$active = "(A.revoked_at=0 AND (A.ends_at=0 OR A.ends_at>?) AND COALESCE(U.status,'0')='1')";
$parameters = [$now];
$where = match($filter) {
    'open'=>"T.completed_at=0 AND $active",
    'late'=>"T.completed_at=0 AND $active AND A.starts_at<=? AND T.due_at>0 AND T.due_at<?",
    'done'=>'T.completed_at>0',
    'inactive'=>"T.completed_at=0 AND NOT $active",
};
if ($filter === 'done') $parameters=[];
if ($filter === 'late') array_push($parameters,$now,$now);
$rows = RmdSpotlightService::query($db,"SELECT T.*,A.team_role,U.nick,A.user_id,L.name AS league
    FROM rmd_team_task T JOIN rmd_team_assignment A ON A.id=T.assignment_id LEFT JOIN user U ON U.id=A.user_id
    LEFT JOIN liga L ON L.id=A.league_id WHERE $where ORDER BY T.due_at=0,T.due_at,T.id DESC LIMIT 100",$parameters);
?>
<section class="ac-settings-card">
    <nav aria-label="Aufgaben filtern">
        <?php foreach ($filters as $key=>$label): ?><a class="btn btn-secondary" href="?site=rmd-team-tasks&amp;status=<?=$key?>"
            <?=$filter===$key?'aria-current="page"':''?>><?=acEsc($label)?></a><?php endforeach; ?>
    </nav>
    <p><a href="?site=manage&amp;entity=user">Aufgabe in der Benutzerverwaltung zuweisen</a></p>
    <?php if (!$rows): ?><p>Für diesen Filter sind keine Aufgaben vorhanden.</p><?php endif; ?>
    <?php foreach ($rows as $task): ?>
        <article class="ac-module-card">
            <h2><?=acEsc($task['title'])?></h2>
            <p><?=acEsc(RmdTeamCenter::ROLES[$task['team_role']][0]??'')?>
                <?=!empty($task['league'])?' · '.acEsc($task['league']):''?> ·
                <?php if ($task['nick']!==null): ?><a href="?site=rmd-team-roles&amp;user_id=<?=(int)$task['user_id']?>"><?=acEsc($task['nick'])?></a>
                <?php else: ?>Ehemaliges Konto #<?=(int)$task['user_id']?><?php endif; ?>
            </p>
            <?php if ($task['description']!==''): ?><p><?=nl2br(acEsc($task['description']))?></p><?php endif; ?>
            <?php if ($task['due_at']): ?><p>Frist <?=date('d.m.Y H:i',$task['due_at'])?></p><?php endif; ?>
            <p><a href="?site=rmd-admin-notes&amp;target=task&amp;target_id=<?=(int)$task['id']?>">Interne Notizen</a></p>
        </article>
    <?php endforeach; ?>
</section>
