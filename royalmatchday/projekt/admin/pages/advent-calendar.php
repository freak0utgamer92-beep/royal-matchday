<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo createErrorMessage(getMessage('error_access_denied'), '', true);
	return;
}

$year = isset($_REQUEST['year']) ? max(2000, min(2200, (int) $_REQUEST['year'])) : (int) date('Y');
$flash = '';
try {
	AdventCalendarService::ensureSchema($db);
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if ($admin['r_demo']) throw new Exception(getMessage('validationerror_no_changes_as_demo'));
		$action = (string) ($_POST['action'] ?? '');
		$year = max(2000, min(2200, (int) ($_POST['year'] ?? $year)));
		if ($action === 'generate') {
			AdventCalendarService::ensureCalendarForYear($db, $year);
			$flash = createSuccessMessage('Kalender angelegt', 'Der Kalender enthält jetzt 24 Türen mit positiven Standardbelohnungen.', true);
		} elseif ($action === 'reset') {
			AdventCalendarService::resetYear($db, $year);
			$flash = createSuccessMessage('Kalender zurückgesetzt', 'Die 24 Standardtüren wurden neu angelegt.', true);
		} elseif ($action === 'save_door') {
			AdventCalendarService::saveDoor($db, $year, (int) $_POST['day'], $_POST);
			$flash = createSuccessMessage('Tür gespeichert', 'Die Belohnung und Texte wurden aktualisiert.', true);
		}
	}
} catch (Throwable $e) {
	$flash = createErrorMessage('Fehler', $e->getMessage(), true);
}

$doors = AdventCalendarService::getAdminDoors($db, $year);
$years = AdventCalendarService::getAdminYears($db);
$stats = AdventCalendarService::getAdminStats($db, $year);
$selectedDay = isset($_REQUEST['day']) ? max(1, min(24, (int) $_REQUEST['day'])) : 1;
$selected = $doors[$selectedDay - 1] ?? ($doors[0] ?? array());
if (!empty($selected['day'])) foreach ($doors as $door) if ((int) $door['day'] === $selectedDay) $selected = $door;
$effectOptions = array(
	'money' => 'Vereinsbudget', 'fan_popularity' => 'Fanbeliebtheit', 'board_trust' => 'Vorstandsvertrauen',
	'voucher_youth_scout' => 'Gutschein: Jugendscouting', 'voucher_training_camp' => 'Gutschein: Trainingslager',
	'voucher_youth_camp' => 'Gutschein: Jugendcamp', 'voucher_individual_training' => 'Gutschein: Einzeltraining',
	'voucher_fanshop' => 'Gutschein: Fanshop', 'training_bonus' => 'Trainingsbonus', 'youth_development' => 'Jugendentwicklung',
	'salary_discount' => 'Mitarbeiterkosten-Rabatt', 'salary_free_week' => 'Gehaltsfreie Woche', 'campus_grant' => 'Campus-Zuschuss', 'regeneration_bonus' => 'Regenerationsbonus'
);
?>
<h1>Adventskalender</h1>
<p class="muted">Deutsche Kalenderverwaltung für 24 positive, einmalig abholbare Türbelohnungen.</p>
<?= $flash ?>
<div class="row" style="margin-bottom:16px">
  <div class="col-md-3"><div class="alert alert-info"><strong><?= (int) $stats['participants'] ?></strong><br>Teilnehmende Manager</div></div>
  <div class="col-md-3"><div class="alert alert-success"><strong><?= (int) $stats['claims'] ?></strong><br>Geöffnete Türen</div></div>
  <div class="col-md-3"><div class="alert alert-warning"><strong><?= count($doors) ?>/24</strong><br>Türen im Kalender <?= (int) $year ?></div></div>
  <div class="col-md-3"><div class="alert alert-info"><strong><?= escapeOutput((string) getConfig('advent_calendar_timezone', 'Europe/Berlin')) ?></strong><br>Zeitzone</div></div>
</div>
<div class="panel panel-default"><div class="panel-heading"><strong>Kalenderjahre & Grundeinstellungen</strong></div><div class="panel-body">
<form method="post" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap"><input type="hidden" name="action" value="generate"><label>Kalenderjahr<select name="year" class="form-control"><?php foreach ($years as $item): ?><option value="<?= (int) $item['calendar_year'] ?>" <?= (int) $item['calendar_year'] === $year ? 'selected' : '' ?>><?= (int) $item['calendar_year'] ?> (<?= (int) $item['door_count'] ?>/24 Türen)</option><?php endforeach; ?><option value="<?= (int) $year + 1 ?>"><?= (int) $year + 1 ?> (neu)</option></select></label><button class="btn btn-primary" type="submit">Kalender erstellen</button></form>
<p class="muted" style="margin-top:12px">Aktiv: <?= getConfig('advent_calendar_enabled', 1) ? 'Ja' : 'Nein' ?> · Nachholen: <?= getConfig('advent_calendar_allow_catchup', 1) ? 'Ja' : 'Nein' ?> · Tageswechsel: 00:00 Uhr. Diese drei Werte werden in den Modul-Einstellungen gepflegt.</p>
</div></div>
<div class="row"><div class="col-md-4"><div class="panel panel-default"><div class="panel-heading"><strong>Türen <?= (int) $year ?></strong></div><div class="list-group"><?php foreach ($doors as $door): ?><a class="list-group-item <?= (int) $door['day'] === (int) ($selected['day'] ?? 0) ? 'active' : '' ?>" href="?site=advent-calendar-admin&amp;year=<?= (int) $year ?>&amp;day=<?= (int) $door['day'] ?>"><strong>Tür <?= (int) $door['day'] ?></strong> · <?= escapeOutput($door['title']) ?><?php if ((int) $door['highlight']): ?> <span class="label label-warning">Highlight</span><?php endif; ?></a><?php endforeach; ?></div></div><form method="post" onsubmit="return confirm('Kalender wirklich auf die 24 Standardtüren zurücksetzen?')"><input type="hidden" name="action" value="reset"><input type="hidden" name="year" value="<?= (int) $year ?>"><button class="btn btn-warning" type="submit">Jahr neu generieren</button></form></div>
<div class="col-md-8"><div class="panel panel-default"><div class="panel-heading"><strong>Tür <?= (int) ($selected['day'] ?? 0) ?> bearbeiten</strong></div><div class="panel-body"><form method="post"><input type="hidden" name="action" value="save_door"><input type="hidden" name="year" value="<?= (int) $year ?>"><input type="hidden" name="day" value="<?= (int) ($selected['day'] ?? 0) ?>"><div class="row"><div class="col-md-6"><label>Titel<input class="form-control" name="title" maxlength="120" value="<?= htmlspecialchars((string) ($selected['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></label></div><div class="col-md-6"><label>Untertitel<input class="form-control" name="subtitle" maxlength="255" value="<?= htmlspecialchars((string) ($selected['subtitle'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></label></div></div><label>Text vor dem Öffnen<textarea class="form-control" name="before_text" rows="2"><?= htmlspecialchars((string) ($selected['before_text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></label><label>Text nach dem Öffnen<textarea class="form-control" name="after_text" rows="2"><?= htmlspecialchars((string) ($selected['after_text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></label><label><input type="checkbox" name="highlight" value="1" <?= !empty($selected['highlight']) ? 'checked' : '' ?>> Highlight-Tür</label><hr><h4>Belohnung</h4><div class="row"><div class="col-md-6"><label>Effekt<select class="form-control" name="effect_type"><?php foreach ($effectOptions as $key => $label): ?><option value="<?= escapeOutput($key) ?>" <?= ($selected['rewards'][0]['effect_type'] ?? '') === $key ? 'selected' : '' ?>><?= escapeOutput($label) ?></option><?php endforeach; ?></select></label></div><div class="col-md-3"><label>Art<select class="form-control" name="reward_type"><option value="fixed">Fester Wert</option><option value="add" <?= ($selected['rewards'][0]['reward_type'] ?? '') === 'add' ? 'selected' : '' ?>>Hinzufügen</option><option value="set" <?= ($selected['rewards'][0]['reward_type'] ?? '') === 'set' ? 'selected' : '' ?>>Auf Wert setzen</option></select></label></div><div class="col-md-3"><label>Wert<input class="form-control" type="number" min="0" step="0.01" name="value" value="<?= htmlspecialchars((string) ($selected['rewards'][0]['value'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"></label></div></div><label>Belohnungsbezeichnung<input class="form-control" name="label" maxlength="255" value="<?= htmlspecialchars((string) ($selected['rewards'][0]['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></label><div class="row"><div class="col-md-6"><label>Fallback-Effekt<select class="form-control" name="fallback_effect_type"><option value="">Kein Fallback</option><?php foreach ($effectOptions as $key => $label): ?><option value="<?= escapeOutput($key) ?>" <?= ($selected['rewards'][0]['fallback_effect_type'] ?? '') === $key ? 'selected' : '' ?>><?= escapeOutput($label) ?></option><?php endforeach; ?></select></label></div><div class="col-md-6"><label>Fallback-Wert<input class="form-control" type="number" min="0" step="0.01" name="fallback_value" value="<?= htmlspecialchars((string) ($selected['rewards'][0]['fallback_value'] ?? 0), ENT_QUOTES, 'UTF-8') ?>"></label></div></div><button class="btn btn-primary" type="submit">Tür speichern</button></form></div></div></div></div>
<p class="alert alert-info">Primäre Belohnung und Fallback werden sicher als Snapshot gespeichert. Mehrere Belohnungen der Standardtüren bleiben beim Zurücksetzen erhalten; die Einzelbearbeitung verwaltet den ersten Effekt.</p>
