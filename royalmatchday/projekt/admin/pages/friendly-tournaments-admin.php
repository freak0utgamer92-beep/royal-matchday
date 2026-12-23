<?php
echo '<h1>' . escapeOutput(getMessage('friendly-tournaments-admin_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

FriendlyTournamentService::ensureSchema($db);

$flash = '';
$name = isset($_POST['name']) ? trim((string) $_POST['name']) : '';
$startAt = isset($_POST['start_at']) ? trim((string) $_POST['start_at']) : '';
$deadlineAt = isset($_POST['deadline_at']) ? trim((string) $_POST['deadline_at']) : '';
$isActive = isset($_POST['is_active']) ? 1 : 0;
$maxParticipants = max(2, min(128, (int) ($_POST['max_participants'] ?? 32)));
$prizeMoney = max(0, (int) ($_POST['prize_money'] ?? 0));
$scopeLabel = trim((string) ($_POST['scope_label'] ?? 'International'));

if (isset($_POST['action']) && $_POST['action'] === 'create_tournament') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			if (!strlen($name)) {
				throw new Exception(getMessage('friendlytournament_admin_err_name'));
			}
			$startTs = (int) strtotime($startAt);
			$deadlineTs = (int) strtotime($deadlineAt);
			if ($startTs < 1 || $deadlineTs < 1) {
				throw new Exception(getMessage('friendlytournament_admin_err_datetime'));
			}
			if ($deadlineTs >= $startTs) {
				throw new Exception(getMessage('friendlytournament_admin_err_deadline_before_start'));
			}
			$db->queryInsert(array(
				'name' => $name,
				'start_ts' => $startTs,
				'signup_deadline_ts' => $deadlineTs,
				'created_ts' => (int) getNowAsTimestamp(),
				'created_by_user_id' => (int) ($admin['id'] ?? 0),
				'max_participants' => $maxParticipants,
				'prize_money' => $prizeMoney,
				'scope_label' => $scopeLabel,
				'is_active' => $isActive ? 1 : 0
			), 'friendly_tournament');
			$flash = createSuccessMessage(getMessage('alert_save_success'), getMessage('friendlytournament_admin_create_success'), true);
			$name = '';
			$startAt = '';
			$deadlineAt = '';
			$isActive = 1;
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'toggle_active') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$tid = (int) ($_POST['tournament_id'] ?? 0);
		$newValue = (int) ($_POST['new_value'] ?? 0);
		if ($tid > 0) {
			$db->queryUpdate(array('is_active' => ($newValue ? 1 : 0)), 'friendly_tournament', 'id = %d', $tid);
			$flash = createSuccessMessage(getMessage('alert_save_success'), getMessage('friendlytournament_admin_toggle_success'), true);
		}
	}
}

echo $flash;
?>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="create_tournament" />

	<div class="control-group">
		<label class="control-label" for="max_participants"><strong>Maximale Teilnehmer</strong></label>
		<div class="controls"><input type="number" id="max_participants" name="max_participants" min="2" max="128" value="<?php echo (int) $maxParticipants; ?>" required /></div>
	</div>
	<div class="control-group">
		<label class="control-label" for="prize_money"><strong>Preisgeld</strong></label>
		<div class="controls"><input type="number" id="prize_money" name="prize_money" min="0" value="<?php echo (int) $prizeMoney; ?>" /></div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scope_label"><strong>Bereich / Region</strong></label>
		<div class="controls"><input type="text" id="scope_label" name="scope_label" maxlength="80" value="<?php echo escapeOutput($scopeLabel); ?>" /></div>
	</div>

	<div class="control-group">
		<label class="control-label" for="name"><strong><?php echo escapeOutput(getMessage('friendlytournament_admin_name')); ?></strong></label>
		<div class="controls">
			<input type="text" id="name" name="name" class="input-xxlarge" maxlength="150" required value="<?php echo escapeOutput($name); ?>" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="start_at"><strong><?php echo escapeOutput(getMessage('friendlytournament_admin_start')); ?></strong></label>
		<div class="controls">
			<input type="datetime-local" id="start_at" name="start_at" required value="<?php echo escapeOutput($startAt); ?>" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="deadline_at"><strong><?php echo escapeOutput(getMessage('friendlytournament_admin_deadline')); ?></strong></label>
		<div class="controls">
			<input type="datetime-local" id="deadline_at" name="deadline_at" required value="<?php echo escapeOutput($deadlineAt); ?>" />
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="is_active" value="1"<?php echo $isActive ? ' checked' : ''; ?> />
				<?php echo escapeOutput(getMessage('friendlytournament_admin_active')); ?>
			</label>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo escapeOutput(getMessage('friendlytournament_admin_create')); ?></button>
	</div>
</form>

<?php
$rows = array();
$res = $db->querySelect('*', 'friendly_tournament', '1=1 ORDER BY start_ts DESC, id DESC');
while ($row = $res->fetch_array()) {
	$rows[] = $row;
}
$res->free();
?>
<h3><?php echo escapeOutput(getMessage('friendlytournament_admin_existing')); ?></h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>ID</th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_name')); ?></th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_start')); ?></th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_deadline')); ?></th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_participants')); ?></th>
		<th>Preisgeld</th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_participant_list')); ?></th>
		<th><?php echo escapeOutput(getMessage('friendlytournament_admin_active')); ?></th>
		<th><?php echo escapeOutput(getMessage('entity_actions')); ?></th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $r): ?>
		<?php
		$tid = (int) ($r['id'] ?? 0);
		$pr = $db->querySelect('COUNT(*) AS n', 'friendly_tournament_participant', 'tournament_id = %d', $tid, 1);
		$prow = $pr->fetch_array();
		$pr->free();
		$pcount = (int) ($prow['n'] ?? 0);
		$participants = array();
		$plistRes = $db->querySelect(
			'C.name',
			'friendly_tournament_participant AS TP INNER JOIN verein AS C ON C.id = TP.club_id',
			'TP.tournament_id = %d ORDER BY C.name ASC',
			$tid
		);
		while ($p = $plistRes->fetch_array()) {
			$participants[] = (string) ($p['name'] ?? '');
		}
		$plistRes->free();
		?>
		<tr>
			<td><?php echo $tid; ?></td>
			<td><?php echo escapeOutput((string) ($r['name'] ?? '')); ?></td>
			<td><?php echo escapeOutput(date('d.m.Y H:i', (int) ($r['start_ts'] ?? 0))); ?></td>
			<td><?php echo escapeOutput(date('d.m.Y H:i', (int) ($r['signup_deadline_ts'] ?? 0))); ?></td>
			<td><?php echo $pcount; ?></td>
			<td><?php echo number_format((int) ($r['prize_money'] ?? 0), 0, ',', '.'); ?> €</td>
			<td>
				<?php if (count($participants)): ?>
					<?php echo escapeOutput(implode(', ', $participants)); ?>
				<?php else: ?>
					&mdash;
				<?php endif; ?>
			</td>
			<td><?php echo ((int) ($r['is_active'] ?? 0) === 1) ? '<span class="label label-success">Aktiv</span>' : '<span class="label">Inaktiv</span>'; ?></td>
			<td>
				<form method="post" style="display:inline;">
					<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
					<input type="hidden" name="action" value="toggle_active" />
					<input type="hidden" name="tournament_id" value="<?php echo $tid; ?>" />
					<input type="hidden" name="new_value" value="<?php echo ((int) ($r['is_active'] ?? 0) === 1) ? '0' : '1'; ?>" />
					<button type="submit" class="btn btn-mini"><?php echo ((int) ($r['is_active'] ?? 0) === 1) ? 'Deaktivieren' : 'Aktivieren'; ?></button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
