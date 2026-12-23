<?php
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}
if (!class_exists('ClubRelationsService')) {
	echo '<p>ClubRelationsService nicht gefunden.</p>';
	return;
}
if (!ClubCultureService::ready($db)) {
	echo '<p>Bitte wende zuerst die Datenbankmigration 202611280005 an.</p>';
	return;
}
$reactionsReady = FanCenterDashboard::hasTable($db,FanclubReactionsService::T_TEMPLATE)
	&& FanCenterDashboard::hasTable($db,FanclubReactionsService::T_RULE);
$flash = '';
$tokenField = '<input type="hidden" name="culture_token" value="'.escapeOutput(ClubCultureService::token()).'">';
if (($_SERVER['REQUEST_METHOD']??'')==='POST') ClubCultureService::requirePost();

if (isset($_POST['cr_delete_relation']) && empty($admin['r_demo'])) {
	FanCenterService::query($db,"UPDATE club_relation SET status='ended',updated_ts=? WHERE id=?",[getNowAsTimestamp(),(int)($_POST['relation_id']??0)]);
	$flash = '<p class="alert alert-success">Vereinseintrag archiviert.</p>';
}
if (isset($_POST['cr_delete_fanclub']) && empty($admin['r_demo'])) {
	FanCenterService::query($db,"UPDATE fanclub SET culture_status='dissolved',members_count=0,updated_ts=? WHERE id=?",[getNowAsTimestamp(),(int)($_POST['fanclub_id']??0)]);
	$flash = '<p class="alert alert-success">Fanclub archiviert.</p>';
}
if (isset($_POST['cr_create_relation']) && empty($admin['r_demo'])) {
	$a = (int) ($_POST['club_a_id'] ?? 0);
	$b = (int) ($_POST['club_b_id'] ?? 0);
	try {
		ClubCultureService::saveHistoricalRivalry($db,$a,$b,(string)($_POST['origin']??''),(string)($_POST['rivalry_name']??''),(int)($_POST['strength']??0));
		$flash = '<p class="alert alert-success">Historische Rivalität gespeichert.</p>';
	} catch (Exception $e) {
		$flash = '<p class="alert alert-error">' . escapeOutput($e->getMessage()) . '</p>';
	}
}
if (isset($_POST['cr_save_fanclub']) && empty($admin['r_demo'])) {
	try {
		ClubCultureService::saveAdminFanclub($db,(int)($_POST['club_id']??0),(int)($_POST['fanclub_id']??0),trim((string)($_POST['name']??'')),
			trim((string)($_POST['country']??'')),trim((string)($_POST['location']??'')),(string)($_POST['kind']??''),(int)($_POST['members']??0));
		$flash='<p class="alert alert-success">Fanclub gespeichert.</p>';
	} catch (RuntimeException $error) {
		$flash='<p class="alert alert-error">'.escapeOutput($error->getMessage()).'</p>';
	}
}
if (isset($_POST['cr_create_banner_template']) && empty($admin['r_demo']) && $reactionsReady) {
	FanclubReactionsService::createTemplate(
		$db,
		(string) ($_POST['trigger_key'] ?? ''),
		(string) ($_POST['banner_text'] ?? ''),
		(string) ($_POST['visibility'] ?? 'both')
	);
	$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('clubrelations_admin_banner_saved')) . '</p>';
}
if (isset($_POST['cr_delete_banner_template']) && empty($admin['r_demo']) && $reactionsReady) {
	FanclubReactionsService::deleteTemplate($db, (int) ($_POST['template_id'] ?? 0));
	$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('clubrelations_admin_banner_deleted')) . '</p>';
}
if (isset($_POST['cr_save_reaction_rules']) && empty($admin['r_demo']) && $reactionsReady) {
	$ruleKeys = isset($_POST['rule_trigger']) && is_array($_POST['rule_trigger']) ? $_POST['rule_trigger'] : array();
	$ruleChance = isset($_POST['rule_chance']) && is_array($_POST['rule_chance']) ? $_POST['rule_chance'] : array();
	$ruleCooldown = isset($_POST['rule_cooldown']) && is_array($_POST['rule_cooldown']) ? $_POST['rule_cooldown'] : array();
	foreach ($ruleKeys as $idx => $rk) {
		$rk = (string) $rk;
		$chance = isset($ruleChance[$idx]) ? (int) $ruleChance[$idx] : 20;
		$cooldown = isset($ruleCooldown[$idx]) ? (int) $ruleCooldown[$idx] : 72;
		FanclubReactionsService::upsertRule($db, $rk, $chance, $cooldown);
	}
	$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('clubrelations_admin_rules_saved')) . '</p>';
}

$clubs = array();
$res = $db->querySelect(array('id' => 'id', 'name' => 'name'), 'verein',
	"nationalteam = '0' AND team_type = 'first' ORDER BY name ASC", array(), 1000);
while ($row = $res->fetch_array()) $clubs[] = $row;
$res->free();
$relations = ClubRelationsService::getAllRelationsAdmin($db, 500);
$fanclubs = ClubRelationsService::getAllFanclubsAdmin($db, 500);
$bannerTemplates = $reactionsReady ? FanclubReactionsService::getTemplates($db) : array();
$reactionRules = $reactionsReady ? FanclubReactionsService::getRules($db) : array();
$triggerLabels = array(
	'star_sale' => getMessage('clubrelations_admin_trigger_star_sale'),
	'derby_loss' => getMessage('clubrelations_admin_trigger_derby_loss'),
	'late_winner' => getMessage('clubrelations_admin_trigger_late_winner'),
	'upset_win' => getMessage('clubrelations_admin_trigger_upset_win'),
);
$visibilityLabels = array(
	'both' => getMessage('clubrelations_admin_vis_both'),
	'ticker' => getMessage('clubrelations_admin_vis_ticker'),
	'magazine' => getMessage('clubrelations_admin_vis_magazine'),
);
$relationTypeLabels = array(
	'partner' => getMessage('clubrelations_admin_type_partner'),
	'derby' => getMessage('clubrelations_admin_type_derby'),
);
$statusLabels = array(
	'pending' => getMessage('clubrelations_admin_status_pending'),
	'accepted' => getMessage('clubrelations_admin_status_accepted'),
	'rejected' => getMessage('clubrelations_admin_status_rejected'),
	'cancelled' => getMessage('clubrelations_admin_status_cancelled'),
);
?>
<h1><?php echo escapeOutput(getMessage('clubrelations_admin_title')); ?></h1>
<?php echo $flash; ?>
<?php
$growthFactor=(float)FanCenterService::settings($db)['club_growth'];
$samples=['Kleiner Verein'=>[25,56,59],'Etablierter Verein'=>[100,70,74],'Internationaler Verein'=>[350,81,83]];
?>
<details>
	<summary>Mitgliederentwicklung simulieren</summary>
	<table class="table table-striped">
		<thead><tr><th>Beispielprofil</th><th>Stimmung</th><th>Bindung</th><th>Beginn</th><th>Nach 6 Monaten</th><th>Nach 12 Monaten</th><th>Nach 36 Monaten</th></tr></thead>
		<tbody>
		<?php foreach ($samples as $label=>[$start,$mood,$binding]) {
			$members=$start;
			$growth=ClubCultureService::monthlyGrowth($mood,$binding,$growthFactor);
			$series=[];
			for ($month=1;$month<=36;$month++) {
				$members=max(0,min(65000,$members+(int)round($members*$growth)));
				if (in_array($month,[6,12,36],true)) $series[]=$members;
			}
		?><tr><th><?= escapeOutput($label) ?></th><td><?= $mood ?> %</td><td><?= $binding ?> %</td><td><?= $start ?></td><?php foreach ($series as $value) { ?><td><?= number_format($value,0,',','.') ?></td><?php } ?></tr><?php } ?>
		</tbody>
	</table>
	<p>Konstante Testbedingungen für den monatlichen Mitgliederwechsel. Gründungen, reale Spielereignisse und Änderungen der Fanbasis sind in dieser Vorschau ausgeklammert.</p>
</details>

<h3>Historische Rivalität erfassen oder bearbeiten</h3>
<form method="post" class="form-inline">
	<?= $tokenField ?>
	<select name="club_a_id"><?php foreach ($clubs as $c) { ?><option value="<?php echo (int) $c['id']; ?>"><?php echo escapeOutput($c['name']); ?></option><?php } ?></select>
	<select name="club_b_id"><?php foreach ($clubs as $c) { ?><option value="<?php echo (int) $c['id']; ?>"><?php echo escapeOutput($c['name']); ?></option><?php } ?></select>
	<select name="origin" aria-label="Rivalitätsart">
		<?php foreach (array_slice(ClubCultureService::ORIGINS,0,3,true) as $code=>$label) { ?><option value="<?= escapeOutput($code) ?>"><?= escapeOutput($label) ?></option><?php } ?>
	</select>
	<input name="rivalry_name" required maxlength="120" placeholder="Name der Rivalität">
	<label>Intensität <input class="input-small" name="strength" type="number" min="1" max="100" required></label>
	<button class="btn btn-primary" type="submit" name="cr_create_relation" value="1">Rivalität speichern</button>
</form>

<h3><?php echo escapeOutput(getMessage('clubrelations_admin_relations')); ?></h3>
<table class="table table-striped table-bordered">
	<thead><tr>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_id')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_type')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_club_a')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_club_b')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_status')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_initiator')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_updated')); ?></th>
		<th></th>
	</tr></thead>
	<tbody>
	<?php foreach ($relations as $r) { ?>
		<tr>
			<td><?php echo (int) $r['id']; ?></td>
			<td><?php $rt = (string) $r['relation_type']; echo escapeOutput(isset($relationTypeLabels[$rt]) ? (string) $relationTypeLabels[$rt] : $rt); ?></td>
			<td><?php echo escapeOutput($r['club_a_name']); ?></td>
			<td><?php echo escapeOutput($r['club_b_name']); ?></td>
			<td><?php $st = (string) $r['status']; echo escapeOutput(isset($statusLabels[$st]) ? (string) $statusLabels[$st] : $st); ?></td>
			<td><?php echo escapeOutput($r['initiator_name']); ?></td>
			<td><?php echo escapeOutput(date('d.m.Y H:i', (int) $r['updated_ts'])); ?></td>
			<td>
				<form method="post" style="margin:0;">
					<?= $tokenField ?>
					<input type="hidden" name="relation_id" value="<?php echo (int) $r['id']; ?>" />
					<button class="btn btn-mini" type="submit" name="cr_delete_relation" value="1">Archivieren</button>
				</form>
			</td>
		</tr>
	<?php } ?>
	</tbody>
</table>

<?php if ($reactionsReady) { ?>
<h4><?php echo escapeOutput(getMessage('clubrelations_admin_reaction_rules')); ?></h4>
<form method="post">
	<?= $tokenField ?>
	<table class="table table-striped table-bordered">
		<thead><tr>
			<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_trigger')); ?></th>
			<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_chance')); ?></th>
			<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_cooldown')); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ($reactionRules as $idx => $r) { ?>
			<tr>
				<td>
					<?php $tk = (string) $r['trigger_key']; echo escapeOutput(isset($triggerLabels[$tk]) ? (string) $triggerLabels[$tk] : $tk); ?>
					<input type="hidden" name="rule_trigger[<?php echo (int) $idx; ?>]" value="<?php echo escapeOutput($r['trigger_key']); ?>" />
				</td>
				<td><input type="number" name="rule_chance[<?php echo (int) $idx; ?>]" min="0" max="100" value="<?php echo (int) $r['chance_percent']; ?>" class="input-small" /></td>
				<td><input type="number" name="rule_cooldown[<?php echo (int) $idx; ?>]" min="1" max="2160" value="<?php echo (int) $r['cooldown_hours']; ?>" class="input-small" /></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
	<button class="btn btn-primary" type="submit" name="cr_save_reaction_rules" value="1"><?php echo escapeOutput(getMessage('clubrelations_admin_rules_save_btn')); ?></button>
</form>

<h3><?php echo escapeOutput(getMessage('clubrelations_admin_banners_title')); ?></h3>
<form method="post" class="form-inline">
	<?= $tokenField ?>
	<select name="trigger_key">
		<option value="star_sale"><?php echo escapeOutput(getMessage('clubrelations_admin_trigger_star_sale')); ?></option>
		<option value="derby_loss"><?php echo escapeOutput(getMessage('clubrelations_admin_trigger_derby_loss')); ?></option>
		<option value="late_winner"><?php echo escapeOutput(getMessage('clubrelations_admin_trigger_late_winner')); ?></option>
		<option value="upset_win"><?php echo escapeOutput(getMessage('clubrelations_admin_trigger_upset_win')); ?></option>
	</select>
	<select name="visibility">
		<option value="both"><?php echo escapeOutput(getMessage('clubrelations_admin_vis_both')); ?></option>
		<option value="ticker"><?php echo escapeOutput(getMessage('clubrelations_admin_vis_ticker')); ?></option>
		<option value="magazine"><?php echo escapeOutput(getMessage('clubrelations_admin_vis_magazine')); ?></option>
	</select>
	<input type="text" name="banner_text" class="input-xxlarge" maxlength="255" placeholder="<?php echo escapeOutput(getMessage('clubrelations_admin_banner_placeholder')); ?>" />
	<button class="btn btn-primary" type="submit" name="cr_create_banner_template" value="1"><?php echo escapeOutput(getMessage('clubrelations_admin_banner_save_btn')); ?></button>
</form>
<table class="table table-striped table-bordered">
	<thead><tr>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_id')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_trigger')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_visibility')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_text')); ?></th>
		<th></th>
	</tr></thead>
	<tbody>
	<?php foreach ($bannerTemplates as $t) { ?>
		<tr>
			<td><?php echo (int) $t['id']; ?></td>
			<td><?php $tk = (string) $t['trigger_key']; echo escapeOutput(isset($triggerLabels[$tk]) ? (string) $triggerLabels[$tk] : $tk); ?></td>
			<td><?php $vz = (string) $t['visibility']; echo escapeOutput(isset($visibilityLabels[$vz]) ? (string) $visibilityLabels[$vz] : $vz); ?></td>
			<td><?php echo escapeOutput($t['banner_text']); ?></td>
			<td>
				<form method="post" style="margin:0;">
					<?= $tokenField ?>
					<input type="hidden" name="template_id" value="<?php echo (int) $t['id']; ?>" />
					<button class="btn btn-danger btn-mini" type="submit" name="cr_delete_banner_template" value="1"><?php echo escapeOutput(getMessage('clubrelations_admin_delete')); ?></button>
				</form>
			</td>
		</tr>
	<?php } ?>
	</tbody>
</table>

<?php } ?>
<h3>Fanclub erfassen oder bearbeiten</h3>
<form method="post" class="form-inline">
	<?= $tokenField ?>
	<label>Verein <select name="club_id"><?php foreach ($clubs as $c) { ?><option value="<?= (int)$c['id'] ?>"><?= escapeOutput($c['name']) ?></option><?php } ?></select></label>
	<label>ID bei Bearbeitung <input type="number" class="input-small" min="1" name="fanclub_id"></label>
	<label>Name <input required name="name" maxlength="80"></label>
	<label>Land <input required name="country" maxlength="80"></label>
	<label>Ort <input name="location" maxlength="120"></label>
	<label>Reichweite <select name="kind"><?php foreach (ClubCultureService::FAN_TYPES as $code=>$label) { ?><option value="<?= escapeOutput($code) ?>"><?= escapeOutput($label) ?></option><?php } ?></select></label>
	<label>Mitglieder <input required type="number" name="members" min="0" max="65000" class="input-small"></label>
	<button class="btn btn-primary" type="submit" name="cr_save_fanclub" value="1">Fanclub speichern</button>
</form>
<h3><?php echo escapeOutput(getMessage('clubrelations_admin_fanclubs')); ?></h3>
<table class="table table-striped table-bordered">
	<thead><tr>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_id')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_club')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_name')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_founder')); ?></th>
		<th><?php echo escapeOutput(getMessage('clubrelations_admin_col_members')); ?></th>
		<th></th>
	</tr></thead>
	<tbody>
	<?php foreach ($fanclubs as $f) { ?>
		<tr>
			<td><?php echo (int) $f['id']; ?></td>
			<td><?php echo escapeOutput($f['club_name']); ?></td>
			<td><?php echo escapeOutput($f['name']); ?></td>
			<td><?php echo escapeOutput($f['creator_nick']); ?></td>
			<td><?php echo (int) $f['members_count']; ?></td>
			<td>
				<form method="post" style="margin:0;">
					<?= $tokenField ?>
					<input type="hidden" name="fanclub_id" value="<?php echo (int) $f['id']; ?>" />
					<button class="btn btn-mini" type="submit" name="cr_delete_fanclub" value="1">Archivieren</button>
				</form>
			</td>
		</tr>
	<?php } ?>
	</tbody>
</table>
