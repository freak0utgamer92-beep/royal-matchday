<?php

echo '<h1>' . escapeOutput(getMessage('club_world_ranking_admin_navlabel')) . '</h1>';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('ClubWorldRankingService')) {
	throw new Exception('ClubWorldRankingService not available.');
}
ClubWorldRankingService::ensureSchema($db);

echo '<p>' . escapeOutput(getMessage('club_world_ranking_admin_intro')) . '</p>';

if (isset($_POST['rebuild']) && $_POST['rebuild'] === '1') {
	ClubWorldRankingService::rebuildAllFromMatches($db);
	echo '<div class="alert alert-success">' . escapeOutput(getMessage('club_world_ranking_admin_done')) . '</div>';
}

echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<input type="hidden" name="rebuild" value="1" />';
echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('club_world_ranking_admin_rebuild')) . '</button>';
echo '</form>';

?>
