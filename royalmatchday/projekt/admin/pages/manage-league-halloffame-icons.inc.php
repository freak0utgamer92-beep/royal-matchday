<?php
if (!isset($entity) || $entity !== 'league' || !class_exists('HallOfFameService') || !HallOfFameService::isEnabled()) {
	return;
}
$hofLeagueId = isset($row['id']) ? (int) $row['id'] : 0;
if ($hofLeagueId < 1) {
	return;
}
$hofIconsUrl = 'index.php?site=halloffame-award-icons&amp;league_id=' . $hofLeagueId;
?>
<div class="alert alert-info" style="margin-top:16px">
	<strong><?php echo escapeOutput(getMessage('halloffame_icons_league_box_title')); ?></strong><br/>
	<?php echo escapeOutput(getMessage('halloffame_icons_league_box_text')); ?>
	<a href="<?php echo $hofIconsUrl; ?>"><?php echo escapeOutput(getMessage('halloffame_award_icons_navlabel')); ?></a>
</div>
