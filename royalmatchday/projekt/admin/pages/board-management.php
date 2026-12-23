<?php
/**
 * Admin: Vorstand / Managerentlassung — Einstellungen und Kurzinfo.
 */
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

BoardManagementService::ensureSchema($db);

$boardPageFlash = '';
$keys = array(
	'board_system_enabled',
	'board_sender_name',
	'board_fan_min_popularity',
	'board_fan_md_warn1',
	'board_fan_md_warn2',
	'board_fan_md_fire',
	'board_relegation_places',
	'board_rel_md_warn1',
	'board_rel_md_warn2',
	'board_rel_md_fire',
	'board_budget_md_warn1',
	'board_budget_md_warn2',
	'board_budget_md_fire',
	'board_budget_instant_fire',
	'board_takeover_ban_hours',
);

if (isset($_POST['save_board']) && empty($admin['r_demo'])
	&& is_string($_POST['board_token'] ?? null) && hash_equals(FanCenterService::token(), $_POST['board_token'])) {
	$new = array();
	$new['board_system_enabled'] = isset($_POST['board_system_enabled']) ? '1' : '0';
	$new['board_sender_name'] = isset($_POST['board_sender_name']) ? trim((string) $_POST['board_sender_name']) : 'Vorstand';
	if ($new['board_sender_name'] === '') {
		$new['board_sender_name'] = 'Vorstand';
	}
	foreach (array(
		'board_fan_min_popularity', 'board_fan_md_warn1', 'board_fan_md_warn2', 'board_fan_md_fire',
		'board_relegation_places', 'board_rel_md_warn1', 'board_rel_md_warn2', 'board_rel_md_fire',
		'board_budget_md_warn1', 'board_budget_md_warn2', 'board_budget_md_fire', 'board_takeover_ban_hours',
	) as $k) {
		$new[$k] = (string) max(0, (int) ($_POST[$k] ?? 0));
	}
	foreach (['club_board_philosophies','club_board_warnings','club_board_dismissals'] as $key) {
		$new[$key] = isset($_POST[$key]) ? '1' : '0';
	}
	$new['club_board_protection_days'] = (string)max(0,min(90,(int)($_POST['club_board_protection_days']??14)));
	$new['club_board_min_matches'] = (string)max(1,min(34,(int)($_POST['club_board_min_matches']??5)));
	$new['board_budget_instant_fire'] = trim((string) ($_POST['board_budget_instant_fire'] ?? '-2500000'));
	try {
		global $conf;
		ConfigFileWriter::getInstance($conf)->saveSettings($new);
		foreach ($new as $k => $v) {
			$conf[$k] = $v;
		}
		$boardPageFlash = '<p class="alert alert-success">Einstellungen gespeichert.</p>';
	} catch (Exception $e) {
		$boardPageFlash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
} elseif (isset($_POST['save_board']) && !empty($admin['r_demo'])) {
	$boardPageFlash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}

if (isset($_POST['save_board_philosophy']) && empty($admin['r_demo']) && ClubManagementService::ready($db)
	&& is_string($_POST['board_token'] ?? null) && hash_equals(FanCenterService::token(), $_POST['board_token'])) {
	$club = (int)($_POST['board_club'] ?? 0);
	$philosophy = (string)($_POST['board_philosophy'] ?? '');
	if (isset(ClubBoardPolicy::PHILOSOPHIES[$philosophy])) {
		$owner=(int)(ClubManagementService::query($db,'SELECT user_id FROM verein WHERE id=?',[$club])[0]['user_id']??0);
		if ($owner) BoardManagementService::getBoardDashboard($website,$db,$club,$owner);
		ClubManagementService::query($db,"INSERT INTO club_board_policy (club_id,philosophy,changed_at)
			SELECT id,?,? FROM verein WHERE id=? AND nationalteam='0' AND is_reserve=0
			ON DUPLICATE KEY UPDATE changed_at=IF(philosophy<>VALUES(philosophy),VALUES(changed_at),changed_at),philosophy=VALUES(philosophy)",
			[$philosophy,getNowAsTimestamp(),$club]);
		$boardPageFlash = '<p class="alert alert-success">Vereinsphilosophie gespeichert. Bestehende Saisonziele behalten ihre Gewichtung.</p>';
	}
}

function _board_cfg($key, $default = '') {
	$v = getConfig($key,$default);
	return strlen(trim((string) $v)) ? trim((string) $v) : $default;
}
?>
<h1><?php echo escapeOutput(hasMessage('board-management_navlabel') ? getMessage('board-management_navlabel') : 'Vorstand / Managerentlassung'); ?></h1>
<p class="muted">Der Hintergrundjob <strong>Vorstand / Managerentlassung prüfen</strong> (<code>boardmg</code>) wertet nach Spieltagsschritten Fanbeliebtheit, individuelles Saisonziel, Abstiegsgefahr und Vereinsbudget aus. Die Vereinsphilosophie ordnet zusätzlich Jugend, Transferstrategie und Spielstil für den Manager verständlich ein. Nachrichten gehen an das Postfach (Absender konfigurierbar). Nach Entlassung ist der Verein frei übernehmbar; der User erhält eine Sperre für neue Übernahmen (Stunden).</p>
<?php echo $boardPageFlash; ?>

<form method="post" class="mb-4">
	<input type="hidden" name="board_token" value="<?php echo escapeOutput(FanCenterService::token()); ?>">
 <section class="ac-settings-card">
  <h2>Vorstandssystem</h2>
  <label><input type="checkbox" name="board_system_enabled" value="1" <?=_board_cfg('board_system_enabled','0')==='1'?'checked':''?>> Vorstandssystem aktiv</label>
  <p>Steuert die Auswertung durch den Hintergrundjob. Standardmäßig deaktiviert.</p>
 </section>
 <section class="ac-settings-card">
  <h2>Vereinsphilosophie, Saisonziele und Warnungen</h2>
  <label><input type="checkbox" name="club_board_philosophies" value="1" <?=_board_cfg('club_board_philosophies','1')==='1'?'checked':''?>> Vorstandsphilosophien und Saisonziele berücksichtigen</label>
  <label><input type="checkbox" name="club_board_warnings" value="1" <?=_board_cfg('club_board_warnings','1')==='1'?'checked':''?>> Warnungen im Postfach senden</label>
 </section>
 <section class="ac-settings-card">
  <h2>Managerschutz</h2>
  <div class="ac-settings-grid">
  <label>Schutzfrist nach Übernahme (Tage)<input type="number" name="club_board_protection_days" min="0" max="90" value="<?=(int)_board_cfg('club_board_protection_days','14')?>"><small>Standardwert 14 Tage</small></label>
  <label>Mindestanzahl Ligaspiele vor Sanktionen<input type="number" name="club_board_min_matches" min="1" max="34" value="<?=(int)_board_cfg('club_board_min_matches','5')?>"><small>Standardwert 5 Spiele</small></label>
  </div>
 </section>
 <section class="ac-settings-card">
  <h2>Automatische Entlassungen</h2>
  <label><input type="checkbox" name="club_board_dismissals" value="1" <?=_board_cfg('club_board_dismissals','0')==='1'?'checked':''?>> Automatische Entlassungen erlauben</label>
  <p>Bei aktivem Vorstandssystem kann der Hintergrundjob einen Manager nach Ablauf der Schutzfrist und anhand der nachstehenden Schwellenwerte entlassen.</p>
 </section>
 <section class="ac-settings-card">
  <h2>Nachrichten und Übernahmesperre</h2>
  <div class="ac-settings-grid">
  <label>Absender im Postfach<input type="text" name="board_sender_name" class="form-control" value="<?=acEsc(_board_cfg('board_sender_name','Vorstand'))?>"></label>
  <label>Übernahmesperre nach Entlassung (Stunden)<input type="number" name="board_takeover_ban_hours" class="form-control" min="1" value="<?=(int)_board_cfg('board_takeover_ban_hours','24')?>"><small>Standardwert 24 Stunden</small></label>
  </div>
 </section>

	<section class="ac-settings-card"><h2>Fanbeliebtheit</h2>
	<p class="small text-muted">Unterhalb Mindestwert zählt jeder neue ausgewertete Spieltag als +1 zur Serie.</p>
	<div class="row g-2 mb-2">
		<div class="col-md-4"><label>Mindest-%</label><input type="number" name="board_fan_min_popularity" class="form-control" min="0" max="100" value="<?php echo (int) _board_cfg('board_fan_min_popularity', '30'); ?>"></div>
		<div class="col-md-4"><label>Stufe 1 ab Spieltagen in Folge</label><input type="number" name="board_fan_md_warn1" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_fan_md_warn1', '3'); ?>"></div>
		<div class="col-md-4"><label>Stufe 2 ab …</label><input type="number" name="board_fan_md_warn2" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_fan_md_warn2', '5'); ?>"></div>
		<div class="col-md-4"><label>Entlassung ab …</label><input type="number" name="board_fan_md_fire" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_fan_md_fire', '6'); ?>"></div>
	</div>

	</section><section class="ac-settings-card"><h2>Sportliche Lage und Saisonziel</h2>
	<p class="small text-muted">Gewertet werden die untersten Plätze der Liga sowie das beim Verein eingetragene Mindest-Saisonziel (<code>min_target_rank</code>). Ein Rang zählt erst nach mindestens einem absolvierten Saisonspiel. Sobald das Ziel wieder erreicht und die Abstiegszone verlassen ist, endet die Negativserie.</p>
	<div class="row g-2 mb-2">
		<div class="col-md-4"><label>Anzahl Abstiegsplätze (von unten)</label><input type="number" name="board_relegation_places" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_relegation_places', '3'); ?>"></div>
		<div class="col-md-4"><label>Stufe 1 ab Spieltagen</label><input type="number" name="board_rel_md_warn1" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_rel_md_warn1', '3'); ?>"></div>
		<div class="col-md-4"><label>Stufe 2 ab …</label><input type="number" name="board_rel_md_warn2" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_rel_md_warn2', '5'); ?>"></div>
		<div class="col-md-4"><label>Entlassung ab …</label><input type="number" name="board_rel_md_fire" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_rel_md_fire', '7'); ?>"></div>
	</div>

	</section><section class="ac-settings-card"><h2>Vereinsbudget</h2>
	<p class="small text-muted">Negatives <code>finanz_budget</code> zählt pro neuem Spieltag. Sanktionen setzen das Ende der Schutzfrist und die festgelegte Mindestzahl an Ligaspielen voraus.</p>
	<div class="row g-2 mb-2">
		<div class="col-md-4"><label>Stufe 1 ab Spieltagen im Minus</label><input type="number" name="board_budget_md_warn1" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_budget_md_warn1', '2'); ?>"></div>
		<div class="col-md-4"><label>Stufe 2 ab …</label><input type="number" name="board_budget_md_warn2" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_budget_md_warn2', '3'); ?>"></div>
		<div class="col-md-4"><label>Entlassung ab …</label><input type="number" name="board_budget_md_fire" class="form-control" min="1" value="<?php echo (int) _board_cfg('board_budget_md_fire', '4'); ?>"></div>
	</div>

	</section><div class="ac-form-actions"><button type="submit" name="save_board" value="1" class="btn btn-primary">Einstellungen speichern</button></div>
</form>

<?php if (ClubManagementService::ready($db) && empty($admin['r_demo'])) { ?>
<form method="post" class="ac-settings-card">
	<h3>Philosophie eines Vereins für künftige Saisons festlegen</h3>
	<input type="hidden" name="board_token" value="<?php echo escapeOutput(FanCenterService::token()); ?>">
	<label>Verein <select required name="board_club">
	<option value="">Auswählen</option>
	<?php foreach (ClubManagementService::query($db,"SELECT V.id,V.name,P.philosophy FROM verein V LEFT JOIN club_board_policy P ON P.club_id=V.id WHERE V.status=1 AND V.nationalteam='0' AND V.is_reserve=0 ORDER BY V.name,V.id") as $club) { ?>
	<option value="<?php echo (int)$club['id']; ?>"><?php echo escapeOutput($club['name'].' · '.(ClubBoardPolicy::PHILOSOPHIES[$club['philosophy']??'balanced'][0]??'Ausgeglichen')); ?></option>
	<?php } ?>
	</select></label>
	<label>Philosophie <select name="board_philosophy">
	<?php foreach (ClubBoardPolicy::PHILOSOPHIES as $key=>[$label]) { ?>
	<option value="<?php echo escapeOutput($key); ?>"><?php echo escapeOutput($label); ?></option>
	<?php } ?>
	</select></label>
	<button type="submit" name="save_board_philosophy" value="1" class="btn btn-primary">Philosophie speichern</button>
</form>
<?php } ?>
<?php require __DIR__.'/staff-center-settings.inc.php'; ?>
<p class="muted small">Die gleichen Schlüssel stehen unter <em>Systemeinstellungen → Simulation</em> zur Verfügung. Job manuell: <em>Admin → Jobs → „Vorstand / Managerentlassung prüfen“</em> ausführen.</p>
