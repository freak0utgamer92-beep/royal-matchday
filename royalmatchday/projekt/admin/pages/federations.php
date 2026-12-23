<?php

if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
} else {
	$page = array('permissionrole' => 'r_admin');
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_admin';
if (!$admin['r_admin'] && !$admin['r_demo'] && (empty($admin[$permRole]))) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

FederationDataService::bootstrap($db);
$flash = '';

if (!empty($admin['r_demo']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
}

if (!$flash && isset($_POST['save_federation'])) {
	$id = (int) $_POST['federation_id'];
	$parentId = (int) $_POST['parent_id'];
	$update = array(
		'name' => trim((string) $_POST['name']),
		'code' => strtoupper(trim((string) $_POST['code'])),
		'country_name' => trim((string) $_POST['country_name']),
		'country_code' => strtoupper(trim((string) $_POST['country_code'])),
		'strictness' => (string) max(0, min(100, (int) $_POST['strictness'])),
		'financial_control' => (string) max(0, min(100, (int) $_POST['financial_control'])),
		'activity' => (string) max(0, min(100, (int) $_POST['activity'])),
		'parent_id' => $parentId > 0 ? (string) $parentId : null,
		'updated_at' => (string) time()
	);
	$db->queryUpdate($update, 'federation', 'id = %d', $id);
	FederationDataService::addSocialEvent($db, $id, 'update', 'Verbandsprofil aktualisiert', 'Der Verband "' . trim((string) $_POST['name']) . '" wurde aktualisiert.');
	$flash = '<p class="alert alert-success">Verband gespeichert.</p>';
}

if (!$flash && isset($_POST['create_federation'])) {
	$parentId = (int) $_POST['new_parent_id'];
	$columns = array(
		'name' => trim((string) $_POST['new_name']),
		'code' => strtoupper(trim((string) $_POST['new_code'])),
		'federation_type' => trim((string) $_POST['new_type']),
		'parent_id' => $parentId > 0 ? (string) $parentId : null,
		'country_code' => strtoupper(trim((string) $_POST['new_country_code'])),
		'country_name' => trim((string) $_POST['new_country_name']),
		'strictness' => (string) max(0, min(100, (int) $_POST['new_strictness'])),
		'financial_control' => (string) max(0, min(100, (int) $_POST['new_financial_control'])),
		'activity' => (string) max(0, min(100, (int) $_POST['new_activity'])),
		'is_system' => '0',
		'created_at' => (string) time(),
		'updated_at' => (string) time()
	);
	$db->queryInsert($columns, 'federation');
	$newId = (int) $db->getLastInsertedId();
	FederationDataService::addSocialEvent($db, $newId, 'create', 'Neuer Verband gegründet', 'Der Verband "' . $columns['name'] . '" wurde neu angelegt.');
	$flash = '<p class="alert alert-success">Verband angelegt.</p>';
}

if (!$flash && isset($_POST['save_league_assignment'])) {
	$leagueId = (int) $_POST['league_id'];
	$federationId = (int) $_POST['league_federation_id'];
	$countryCode = strtoupper(trim((string) $_POST['league_country_code']));
	$db->queryUpdate(
		array(
			'federation_id' => $federationId > 0 ? (string) $federationId : null,
			'country_code' => strlen($countryCode) ? $countryCode : null
		),
		'liga',
		'id = %d',
		$leagueId
	);
	if ($federationId > 0) {
		$fed = FederationDataService::getFederationById($db, $federationId);
		$msgFed = $fed ? (string) $fed['name'] : ('ID ' . $federationId);
		FederationDataService::addSocialEvent($db, $federationId, 'league_assignment', 'Liga-Zuordnung geändert', 'Eine Liga wurde dem Verband "' . $msgFed . '" neu zugewiesen.');
	}
	$flash = '<p class="alert alert-success">Liga-Zuordnung gespeichert.</p>';
}

if (!$flash && isset($_POST['create_reserve_league'])) {
	$name = trim((string) ($_POST['new_reserve_name'] ?? ''));
	$level = max(1, min(20, (int) ($_POST['new_reserve_level'] ?? 1)));
	if ($name === '') {
		$flash = '<p class="alert alert-danger">Bitte einen Namen für die Reserveliga eingeben.</p>';
	} else {
		$db->queryInsert(array(
			'name' => $name,
			'kurz' => 'RL' . $level,
			'land' => 'International',
			'is_reserve' => '1',
			'base_league_id' => null,
			'league_level' => (string) $level,
			'visibility_mode' => 'active',
			'national_cup_eligible' => '0',
			'international_eligible' => '0'
		), 'liga');
		$flash = '<p class="alert alert-success">Internationale Reserveliga angelegt.</p>';
	}
}
if (!$flash && isset($_POST['save_reserve_rules'])) {
	$rid = (int) ($_POST['reserve_league_id'] ?? 0);
	$db->queryUpdate(array(
		'league_level' => (string) max(1, min(20, (int) ($_POST['league_level'] ?? 1))),
		'promote_target_league_id' => (int) ($_POST['promote_target_league_id'] ?? 0) > 0 ? (string) (int) $_POST['promote_target_league_id'] : null,
		'promote_count' => (string) max(0, min(10, (int) ($_POST['promote_count'] ?? 0))),
		'relegate_target_league_id' => (int) ($_POST['relegate_target_league_id'] ?? 0) > 0 ? (string) (int) $_POST['relegate_target_league_id'] : null,
		'relegate_count' => (string) max(0, min(10, (int) ($_POST['relegate_count'] ?? 0)))
	), 'liga', 'id = %d AND is_reserve = 1', $rid);
	$flash = '<p class="alert alert-success">Reserveliga-Regeln gespeichert.</p>';
}
if (!$flash && isset($_POST['assign_reserve_teams'])) {
	$rid = (int) ($_POST['reserve_league_id'] ?? 0);
	$teamIds = isset($_POST['reserve_team_ids']) && is_array($_POST['reserve_team_ids']) ? array_map('intval', $_POST['reserve_team_ids']) : array();
	// Only teams with an actual active squad may enter a reserve league. This
	// is enforced server-side as well as in the selection UI.
	$eligibleIds = array();
	$eligibleRes = $db->connection->query("SELECT DISTINCT V.id FROM `verein` V INNER JOIN `spieler` P ON P.verein_id = V.id AND P.status = '1' WHERE V.is_reserve = 1");
	if ($eligibleRes) {
		while ($eligible = $eligibleRes->fetch_assoc()) $eligibleIds[(int) $eligible['id']] = true;
		$eligibleRes->free();
	}
	$teamIds = array_values(array_unique(array_filter($teamIds, function($teamId) use ($eligibleIds) {
		return $teamId > 0 && isset($eligibleIds[$teamId]);
	})));
	$db->connection->query("UPDATE verein SET liga_id = NULL WHERE is_reserve = 1 AND liga_id = " . $rid);
	foreach ($teamIds as $tid) $db->queryUpdate(array('liga_id' => (string) $rid), 'verein', 'id = %d AND is_reserve = 1', $tid);
	$flash = '<p class="alert alert-success">Teilnehmer der Reserveliga aktualisiert (' . count($teamIds) . ').</p>';
}

if (!$flash && isset($_POST['save_country'])) {
	$countryId = (int) $_POST['country_id'];
	$db->queryUpdate(array(
		'name' => trim((string) $_POST['country_name']),
		'country_code' => strtoupper(trim((string) $_POST['country_code'])),
		'continental_federation_id' => (int) $_POST['continental_federation_id'] > 0 ? (string) (int) $_POST['continental_federation_id'] : null,
		'national_federation_id' => (int) $_POST['national_federation_id'] > 0 ? (string) (int) $_POST['national_federation_id'] : null
	), 'federation_country', 'id = %d', $countryId);
	if ((int) $_POST['national_federation_id'] > 0) {
		FederationDataService::addSocialEvent($db, (int) $_POST['national_federation_id'], 'country_update', 'Landeszuordnung geändert', 'Eine Landeszuordnung wurde aktualisiert.');
	}
	$flash = '<p class="alert alert-success">Land gespeichert.</p>';
}

if (!$flash && isset($_POST['create_country'])) {
	$db->queryInsert(array(
		'name' => trim((string) $_POST['new_country_name']),
		'country_code' => strtoupper(trim((string) $_POST['new_country_code'])),
		'continental_federation_id' => (int) $_POST['new_continental_federation_id'] > 0 ? (string) (int) $_POST['new_continental_federation_id'] : null,
		'national_federation_id' => (int) $_POST['new_national_federation_id'] > 0 ? (string) (int) $_POST['new_national_federation_id'] : null
	), 'federation_country');
	if ((int) $_POST['new_national_federation_id'] > 0) {
		FederationDataService::addSocialEvent($db, (int) $_POST['new_national_federation_id'], 'country_create', 'Neues Land angelegt', 'Ein neues Land wurde einem Nationalverband zugeordnet.');
	}
	$flash = '<p class="alert alert-success">Land angelegt.</p>';
}

if (!$flash && isset($_POST['save_competition'])) {
	$competitionId = (int) $_POST['competition_id'];
	$db->queryUpdate(array(
		'name' => trim((string) $_POST['competition_name']),
		'competition_type' => trim((string) $_POST['competition_type']),
		'federation_id' => (string) max(1, (int) $_POST['competition_federation_id'])
	), 'federation_competition', 'id = %d', $competitionId);
	FederationDataService::addSocialEvent($db, (int) $_POST['competition_federation_id'], 'competition_update', 'Wettbewerb angepasst', 'Ein Wettbewerb wurde aktualisiert.');
	$flash = '<p class="alert alert-success">Wettbewerb gespeichert.</p>';
}

if (!$flash && isset($_POST['create_competition'])) {
	$db->queryInsert(array(
		'name' => trim((string) $_POST['new_competition_name']),
		'competition_type' => trim((string) $_POST['new_competition_type']),
		'federation_id' => (string) max(1, (int) $_POST['new_competition_federation_id']),
		'created_at' => (string) time()
	), 'federation_competition');
	FederationDataService::addSocialEvent($db, (int) $_POST['new_competition_federation_id'], 'competition_create', 'Neuer Wettbewerb', 'Ein neuer Wettbewerb wurde angelegt.');
	$flash = '<p class="alert alert-success">Wettbewerb angelegt.</p>';
}

if (!$flash && isset($_POST['save_rules'])) {
	$federationId = (int) $_POST['rules_federation_id'];
	$rules = FederationDataService::getFederationRulesByFederationId($db, $federationId);
	foreach ($rules as $ruleKey => $ruleValue) {
		$postKey = 'rule_' . $ruleKey;
		if (!isset($_POST[$postKey])) {
			continue;
		}
		FederationDataService::saveFederationRule($db, $federationId, $ruleKey, (string) $_POST[$postKey]);
	}
	FederationDataService::addSocialEvent($db, $federationId, 'rules_update', 'Verbandsregeln geändert', 'Regeln/Regularien wurden für den Verband angepasst.');
	$flash = '<p class="alert alert-success">Regeln gespeichert.</p>';
}

$federations = FederationDataService::getFederations($db);
$federationsByType = array('global' => array(), 'continental' => array(), 'national' => array());
foreach ($federations as $f) {
	$federationsByType[(string) $f['federation_type']][] = $f;
}

$countries = array();
$res = $db->querySelect('*', 'federation_country', '1=1 ORDER BY name ASC');
while ($row = $res->fetch_array()) {
	$countries[] = $row;
}
$res->free();

$leagues = array();
$res = $db->querySelect('id,name,land,federation_id,country_code,is_reserve,league_level,promote_target_league_id,promote_count,relegate_target_league_id,relegate_count', 'liga', '1=1 ORDER BY land ASC, name ASC');
while ($row = $res->fetch_array()) {
	$leagues[] = $row;
}
$res->free();

$competitions = array();
$res = $db->querySelect('*', 'federation_competition', '1=1 ORDER BY name ASC');
while ($row = $res->fetch_array()) {
	$competitions[] = $row;
}
$res->free();
?>
<style>
.ftg-fed-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:20px 0 18px;padding-bottom:10px;border-bottom:1px solid var(--ac-border)}.ftg-fed-tabs button{border:1px solid var(--ac-border);background:var(--ac-card);color:var(--ac-muted);border-radius:5px;padding:9px 14px;font-weight:600}.ftg-fed-tabs button:hover,.ftg-fed-tabs button.is-active{background:var(--ac-red);border-color:var(--ac-red);color:#fff}.ftg-fed-tab[hidden]{display:none!important}.ftg-fed-tab{animation:ftgFedTab .16s ease-out}@keyframes ftgFedTab{from{opacity:.3;transform:translateY(3px)}to{opacity:1;transform:none}}
</style>
<h1><?php echo escapeOutput(getMessage('federations_navlabel')); ?></h1>
<p class="muted">Verwaltung für Verbände, Länder, Ligen-Zuordnung, Wettbewerbe und Regelsätze.</p>
<?php echo $flash; ?>
<nav class="ftg-fed-tabs" aria-label="Bereich auswählen">
	<button type="button" data-fed-tab-button="federations">Verbände</button>
	<button type="button" data-fed-tab-button="leagues">Ligen &amp; Teilnehmer</button>
	<button type="button" data-fed-tab-button="competitions">Wettbewerbe</button>
	<button type="button" data-fed-tab-button="rules">Regeln</button>
</nav>

<section class="ftg-fed-tab" data-fed-tab="federations">
<h3>Verbände</h3>
<div class="table-responsive">
<table class="table table-sm table-bordered">
	<thead><tr><th>ID</th><th>Name</th><th>Code</th><th>Typ</th><th>Parent</th><th>Land</th><th>Strenge</th><th>Finanz</th><th>Aktivität</th><th>Aktion</th></tr></thead>
	<tbody>
	<?php foreach ($federations as $f): ?>
	<tr>
	<form method="post">
		<td><?php echo (int) $f['id']; ?><input type="hidden" name="federation_id" value="<?php echo (int) $f['id']; ?>"></td>
		<td><input type="text" name="name" class="form-control form-control-sm" value="<?php echo escapeOutput($f['name']); ?>"></td>
		<td><input type="text" name="code" class="form-control form-control-sm" value="<?php echo escapeOutput($f['code']); ?>"></td>
		<td><?php echo escapeOutput($f['federation_type']); ?></td>
		<td><select name="parent_id" class="form-select form-select-sm"><option value="0">-</option><?php foreach ($federations as $fp): ?><option value="<?php echo (int) $fp['id']; ?>"<?php echo ((int) $f['parent_id'] === (int) $fp['id']) ? ' selected' : ''; ?>><?php echo escapeOutput($fp['name']); ?></option><?php endforeach; ?></select></td>
		<td><input type="text" name="country_name" class="form-control form-control-sm mb-1" value="<?php echo escapeOutput((string) $f['country_name']); ?>"><input type="text" name="country_code" class="form-control form-control-sm" value="<?php echo escapeOutput((string) $f['country_code']); ?>"></td>
		<td><input type="number" min="0" max="100" name="strictness" class="form-control form-control-sm" value="<?php echo (int) $f['strictness']; ?>"></td>
		<td><input type="number" min="0" max="100" name="financial_control" class="form-control form-control-sm" value="<?php echo (int) $f['financial_control']; ?>"></td>
		<td><input type="number" min="0" max="100" name="activity" class="form-control form-control-sm" value="<?php echo (int) $f['activity']; ?>"></td>
		<td><button class="btn btn-primary btn-sm" type="submit" name="save_federation" value="1">Speichern</button></td>
	</form>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>

<h4>Neuen Verband anlegen</h4>
<form method="post" class="row g-2 mb-4">
	<div class="col-md-2"><input class="form-control" name="new_name" placeholder="Name" required></div>
	<div class="col-md-1"><input class="form-control" name="new_code" placeholder="Code" required></div>
	<div class="col-md-2"><select class="form-select" name="new_type"><option value="global">global</option><option value="continental">continental</option><option value="national">national</option></select></div>
	<div class="col-md-2"><select class="form-select" name="new_parent_id"><option value="0">kein Parent</option><?php foreach ($federations as $fp): ?><option value="<?php echo (int) $fp['id']; ?>"><?php echo escapeOutput($fp['name']); ?></option><?php endforeach; ?></select></div>
	<div class="col-md-1"><input class="form-control" name="new_country_code" placeholder="CC"></div>
	<div class="col-md-2"><input class="form-control" name="new_country_name" placeholder="Land/Region"></div>
	<div class="col-md-1"><input class="form-control" type="number" min="0" max="100" name="new_strictness" placeholder="Str." value="50"></div>
	<div class="col-md-1"><input class="form-control" type="number" min="0" max="100" name="new_financial_control" placeholder="Fin." value="50"></div>
	<div class="col-md-1"><input class="form-control" type="number" min="0" max="100" name="new_activity" placeholder="Akt." value="50"></div>
	<div class="col-md-2"><button class="btn btn-success" type="submit" name="create_federation" value="1">Anlegen</button></div>
</form>

 </section>
<section class="ftg-fed-tab" data-fed-tab="leagues">
<h3>Länder</h3>
<table class="table table-sm table-bordered">
	<thead><tr><th>Name</th><th>Code</th><th>Kontinental</th><th>National</th><th>Aktion</th></tr></thead>
	<tbody>
	<?php foreach ($countries as $country): ?>
	<tr><form method="post">
		<td><input type="hidden" name="country_id" value="<?php echo (int) $country['id']; ?>"><input class="form-control form-control-sm" name="country_name" value="<?php echo escapeOutput($country['name']); ?>"></td>
		<td><input class="form-control form-control-sm" name="country_code" value="<?php echo escapeOutput($country['country_code']); ?>"></td>
		<td><select class="form-select form-select-sm" name="continental_federation_id"><option value="0">-</option><?php foreach ($federationsByType['continental'] as $f): ?><option value="<?php echo (int) $f['id']; ?>"<?php echo ((int) $country['continental_federation_id'] === (int) $f['id']) ? ' selected' : ''; ?>><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></td>
		<td><select class="form-select form-select-sm" name="national_federation_id"><option value="0">-</option><?php foreach ($federationsByType['national'] as $f): ?><option value="<?php echo (int) $f['id']; ?>"<?php echo ((int) $country['national_federation_id'] === (int) $f['id']) ? ' selected' : ''; ?>><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></td>
		<td><button class="btn btn-primary btn-sm" type="submit" name="save_country" value="1">Speichern</button></td>
	</form></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h4>Neues Land anlegen</h4>
<form method="post" class="row g-2 mb-4">
	<div class="col-md-3"><input class="form-control" name="new_country_name" placeholder="Land" required></div>
	<div class="col-md-1"><input class="form-control" name="new_country_code" placeholder="Code" required></div>
	<div class="col-md-3"><select class="form-select" name="new_continental_federation_id"><?php foreach ($federationsByType['continental'] as $f): ?><option value="<?php echo (int) $f['id']; ?>"><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></div>
	<div class="col-md-3"><select class="form-select" name="new_national_federation_id"><?php foreach ($federationsByType['national'] as $f): ?><option value="<?php echo (int) $f['id']; ?>"><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></div>
	<div class="col-md-2"><button class="btn btn-success" type="submit" name="create_country" value="1">Anlegen</button></div>
</form>

<h3>Ligen zuweisen</h3>
<table class="table table-sm table-striped">
	<thead><tr><th>Liga</th><th>Land</th><th>Nationalverband</th><th>Country Code</th><th></th></tr></thead>
	<tbody>
	<?php foreach ($leagues as $league): if ((int) $league['is_reserve'] === 1) continue; ?>
	<tr><form method="post">
		<td><?php echo escapeOutput($league['name']); ?><input type="hidden" name="league_id" value="<?php echo (int) $league['id']; ?>"></td>
		<td><?php echo escapeOutput($league['land']); ?></td>
		<td><select class="form-select form-select-sm" name="league_federation_id"><option value="0">-</option><?php foreach ($federationsByType['national'] as $f): ?><option value="<?php echo (int) $f['id']; ?>"<?php echo ((int) $league['federation_id'] === (int) $f['id']) ? ' selected' : ''; ?>><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></td>
		<td><input class="form-control form-control-sm" name="league_country_code" value="<?php echo escapeOutput((string) $league['country_code']); ?>"></td>
		<td><button class="btn btn-primary btn-sm" type="submit" name="save_league_assignment" value="1">Speichern</button></td>
	</form></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3>Reserveligen · international</h3>
<p class="muted">Hier legst du Reserveliga 1, Reserveliga 2 usw. an. Das Land wird nicht zur Teilnahme oder Spielplanbildung verwendet.</p>
<form method="post" class="row g-2 mb-3">
	<div class="col-md-5"><input class="form-control" name="new_reserve_name" placeholder="z. B. Reserveliga 1" required></div>
	<div class="col-md-2"><input class="form-control" type="number" min="1" max="20" name="new_reserve_level" value="1" placeholder="Ebene"></div>
	<div class="col-md-3"><button class="btn btn-success" type="submit" name="create_reserve_league" value="1">Reserveliga anlegen</button></div>
</form>
<table class="table table-sm table-bordered"><thead><tr><th>Liga</th><th>Ebene</th><th>Aufstieg</th><th>Abstieg</th><th>Teams</th><th>Teilnehmer festlegen</th></tr></thead><tbody>
<?php foreach ($leagues as $league): if ((int) $league['is_reserve'] !== 1) continue; $rc = $db->querySelect('COUNT(*) AS cnt', 'verein', 'liga_id = %d', (int) $league['id'], 1); $rcr = $rc ? $rc->fetch_array() : null; if ($rc) $rc->free(); ?>
<tr><form method="post"><td><?php echo escapeOutput($league['name']); ?><input type="hidden" name="reserve_league_id" value="<?php echo (int) $league['id']; ?>"></td><td><input class="form-control form-control-sm" type="number" name="league_level" min="1" max="20" value="<?php echo (int) ($league['league_level'] ?? 1); ?>"></td><td><select name="promote_target_league_id" class="form-select form-select-sm"><option value="0">kein Ziel</option><?php foreach ($leagues as $x): if ((int)$x['is_reserve']!==1 || (int)$x['id']===(int)$league['id']) continue; ?><option value="<?php echo (int)$x['id']; ?>"<?php echo ((int)($league['promote_target_league_id'] ?? 0)===(int)$x['id'])?' selected':''; ?>><?php echo escapeOutput($x['name']); ?></option><?php endforeach; ?></select><input class="form-control form-control-sm" type="number" name="promote_count" min="0" max="10" value="<?php echo (int)($league['promote_count'] ?? 0); ?>" placeholder="Anzahl"></td><td><select name="relegate_target_league_id" class="form-select form-select-sm"><option value="0">kein Ziel</option><?php foreach ($leagues as $x): if ((int)$x['is_reserve']!==1 || (int)$x['id']===(int)$league['id']) continue; ?><option value="<?php echo (int)$x['id']; ?>"<?php echo ((int)($league['relegate_target_league_id'] ?? 0)===(int)$x['id'])?' selected':''; ?>><?php echo escapeOutput($x['name']); ?></option><?php endforeach; ?></select><input class="form-control form-control-sm" type="number" name="relegate_count" min="0" max="10" value="<?php echo (int)($league['relegate_count'] ?? 0); ?>" placeholder="Anzahl"></td><td><?php echo (int) ($rcr['cnt'] ?? 0); ?></td><td><button class="btn btn-primary btn-sm" type="submit" name="save_reserve_rules" value="1">Regeln speichern</button></td></form></tr>
<?php endforeach; ?></tbody></table>
<h4>Teilnehmer zuordnen</h4>
<?php $reserveTeams = array(); $reserveTeamsRes = $db->connection->query("SELECT V.id,V.name,V.liga_id,COUNT(P.id) AS squad_count FROM `verein` V INNER JOIN `spieler` P ON P.verein_id = V.id AND P.status = '1' WHERE V.is_reserve = 1 GROUP BY V.id,V.name,V.liga_id HAVING COUNT(P.id) > 0 ORDER BY V.name ASC"); if ($reserveTeamsRes) { while ($rt = $reserveTeamsRes->fetch_assoc()) $reserveTeams[] = $rt; $reserveTeamsRes->free(); } foreach ($leagues as $league): if ((int)$league['is_reserve'] !== 1) continue; ?>
<form method="post" class="mb-3"><input type="hidden" name="reserve_league_id" value="<?php echo (int)$league['id']; ?>"><strong><?php echo escapeOutput($league['name']); ?></strong><select name="reserve_team_ids[]" multiple size="6" style="min-width:360px;display:block;margin:6px 0;"><?php foreach ($reserveTeams as $team): ?><option value="<?php echo (int)$team['id']; ?>"<?php echo ((int)($team['liga_id'] ?? 0)===(int)$league['id'])?' selected':''; ?>><?php echo escapeOutput($team['name']); ?> · <?php echo (int)$team['squad_count']; ?> Spieler</option><?php endforeach; ?></select><button class="btn btn-secondary btn-sm" type="submit" name="assign_reserve_teams" value="1">Teilnehmer speichern</button><span class="help-inline">Es werden nur Reserveteams mit aktivem Kader angezeigt. Mehrfachauswahl mit Strg/Cmd.</span></form>
<?php endforeach; ?>

 </section>
<section class="ftg-fed-tab" data-fed-tab="competitions">
<h3>Wettbewerbe</h3>
<table class="table table-sm table-bordered">
	<thead><tr><th>Name</th><th>Typ</th><th>Verband</th><th>Aktion</th></tr></thead>
	<tbody>
	<?php foreach ($competitions as $competition): ?>
	<tr><form method="post">
		<td><input type="hidden" name="competition_id" value="<?php echo (int) $competition['id']; ?>"><input class="form-control form-control-sm" name="competition_name" value="<?php echo escapeOutput($competition['name']); ?>"></td>
		<td><input class="form-control form-control-sm" name="competition_type" value="<?php echo escapeOutput($competition['competition_type']); ?>"></td>
		<td><select class="form-select form-select-sm" name="competition_federation_id"><?php foreach ($federations as $f): ?><option value="<?php echo (int) $f['id']; ?>"<?php echo ((int) $competition['federation_id'] === (int) $f['id']) ? ' selected' : ''; ?>><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></td>
		<td><button class="btn btn-primary btn-sm" type="submit" name="save_competition" value="1">Speichern</button></td>
	</form></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h4>Neuen Wettbewerb anlegen</h4>
<form method="post" class="row g-2 mb-4">
	<div class="col-md-4"><input class="form-control" name="new_competition_name" placeholder="Wettbewerb" required></div>
	<div class="col-md-2"><input class="form-control" name="new_competition_type" placeholder="Typ" value="cup"></div>
	<div class="col-md-4"><select class="form-select" name="new_competition_federation_id"><?php foreach ($federations as $f): ?><option value="<?php echo (int) $f['id']; ?>"><?php echo escapeOutput($f['name']); ?></option><?php endforeach; ?></select></div>
	<div class="col-md-2"><button class="btn btn-success" type="submit" name="create_competition" value="1">Anlegen</button></div>
</form>

 </section>
<section class="ftg-fed-tab" data-fed-tab="rules">
<h3><?php echo escapeOutput(hasMessage('federation_admin_rules_heading') ? getMessage('federation_admin_rules_heading') : 'Regelgeber (Regeln je Verband)'); ?></h3>
<div class="alert alert-info">
	<strong>Hinweis Geldfluss (automatisch):</strong><br>
	Nationalverbände leiten bei passenden Einnahmen automatisch einen Anteil an den Kontinentalverband weiter, Kontinentalverbände entsprechend an die FIFA.<br>
	Relevante Regeln:
	<code>federation_upstream_enabled</code> (0/1),
	<code>federation_upstream_tx_types</code> (CSV, z. B. income_tax,income_fine,intcomp_pool_income),
	<code>national_upstream_pct</code> (National → Kontinental in %),
	<code>fifa_upstream_pct</code> (Kontinental → FIFA in %).
</div>
<?php foreach ($federations as $f): $rules = FederationDataService::getFederationRulesByFederationId($db, (int) $f['id']); ?>
<form method="post" class="card card-body mb-2">
	<h5 style="margin-top:0;"><?php echo escapeOutput($f['name']); ?></h5>
	<input type="hidden" name="rules_federation_id" value="<?php echo (int) $f['id']; ?>">
	<div class="row g-2">
	<?php foreach ($rules as $ruleKey => $ruleValue):
		$ruleLabelKey = 'federation_rule_label_' . $ruleKey;
		$ruleLabel = (function_exists('hasMessage') && hasMessage($ruleLabelKey)) ? getMessage($ruleLabelKey) : $ruleKey;
	?>
		<div class="col-md-3">
			<label class="form-label"><?php echo escapeOutput($ruleLabel); ?></label>
			<input type="text" class="form-control form-control-sm" name="rule_<?php echo escapeOutput($ruleKey); ?>" value="<?php echo escapeOutput($ruleValue); ?>">
		</div>
	<?php endforeach; ?>
	</div>
	<div class="mt-2"><button class="btn btn-primary btn-sm" type="submit" name="save_rules" value="1">Regeln speichern</button></div>
</form>
<?php endforeach; ?>
</section>
<script>
(function () {
	var key = 'ftg-admin-federations-tab';
	var buttons = document.querySelectorAll('[data-fed-tab-button]');
	var panels = document.querySelectorAll('[data-fed-tab]');
	function activate(name) {
		var found = false;
		for (var i = 0; i < panels.length; i++) {
			var active = panels[i].getAttribute('data-fed-tab') === name;
			panels[i].hidden = !active;
			if (active) found = true;
		}
		if (!found) name = 'federations';
		for (var j = 0; j < buttons.length; j++) {
			var selected = buttons[j].getAttribute('data-fed-tab-button') === name;
			buttons[j].className = selected ? 'is-active' : '';
			buttons[j].setAttribute('aria-selected', selected ? 'true' : 'false');
		}
		try { window.sessionStorage.setItem(key, name); } catch (ignore) {}
	}
	for (var i = 0; i < buttons.length; i++) {
		buttons[i].addEventListener('click', function () { activate(this.getAttribute('data-fed-tab-button')); });
	}
	var initial = 'federations';
	try { initial = window.sessionStorage.getItem(key) || initial; } catch (ignore) {}
	activate(initial);
})();
</script>
