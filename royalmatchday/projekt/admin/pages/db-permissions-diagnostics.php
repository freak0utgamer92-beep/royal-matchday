<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

function dbperm_result($label, $ok, $detail = '') {
	echo '<tr>';
	echo '<td>' . escapeOutput($label) . '</td>';
	echo '<td>' . ($ok ? '<span class="label label-success">OK</span>' : '<span class="label label-important">FEHLER</span>') . '</td>';
	echo '<td><code>' . escapeOutput((string) $detail) . '</code></td>';
	echo '</tr>';
}

function dbperm_scalar(DbConnection $db, $sql, $default = '') {
	try { $res = $db->connection->query($sql); }
	catch (mysqli_sql_exception $error) { return $default; }
	if (!$res) {
		return $default;
	}
	$row = $res->fetch_array(MYSQLI_NUM);
	$res->free();
	return $row && isset($row[0]) ? (string) $row[0] : $default;
}

function dbperm_query(DbConnection $db,string $sql): array {
    try { return [(bool)$db->connection->query($sql),'']; }
    catch (mysqli_sql_exception $error) { return [false,$error->getMessage()]; }
}
$database = dbperm_scalar($db, 'SELECT DATABASE()', getConfig('db_name'));
$currentUser = dbperm_scalar($db, 'SELECT CURRENT_USER()', '');
$loginUser = dbperm_scalar($db, 'SELECT USER()', '');
$configuredHost = (string) getConfig('db_host');
$configuredDatabase = (string) getConfig('db_name');
$configuredUser = (string) getConfig('db_user');
$grantUser = "'" . str_replace("'", "''", getConfig('db_user')) . "'@'%'";
if (preg_match('/^(.+)@(.+)$/', $currentUser, $m)) {
	$grantUser = "'" . str_replace("'", "''", $m[1]) . "'@'" . str_replace("'", "''", $m[2]) . "'";
}

$grantSql = "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, TRIGGER\n"
	. "ON `" . str_replace('`', '``', $database) . "`.*\n"
	. "TO " . $grantUser . ";\n"
	. "FLUSH PRIVILEGES;";

$tests = array();
$probeTable = 'db_permission_probe';
$createSql = "CREATE TABLE IF NOT EXISTS `" . $probeTable . "` ("
	. "`id` int unsigned NOT NULL AUTO_INCREMENT,"
	. "`probe_key` varchar(64) NOT NULL,"
	. "`probe_value` varchar(64) NOT NULL DEFAULT '',"
	. "`created_at` int unsigned NOT NULL DEFAULT 0,"
	. "PRIMARY KEY (`id`)"
	. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

[$ok,$detail] = dbperm_query($db,$createSql);
$tests[] = array('CREATE/ALTER-Basis', $ok, $ok ? 'Probe-Tabelle verfuegbar.' : $detail);

$insertId = 0;
if ($ok) {
	$key = 'probe-' . substr(sha1(uniqid('', true)), 0, 16);
	[$insert,$detail] = dbperm_query($db,
		"INSERT INTO `" . $probeTable . "` (`probe_key`,`probe_value`,`created_at`) VALUES ('"
		. $db->connection->real_escape_string($key) . "','insert'," . (int) getNowAsTimestamp() . ")"
	);
	$insertId = $insert ? (int) $db->connection->insert_id : 0;
	$tests[] = array('INSERT', $insert, $insert ? 'Probe-ID ' . $insertId : $detail);

	[$update,$detail] = $insertId > 0
		? dbperm_query($db,"UPDATE `" . $probeTable . "` SET `probe_value`='update' WHERE `id`=" . $insertId)
		: [false,'Kein Probe-Datensatz vorhanden.'];
	$tests[] = array('UPDATE', $update, $update ? 'Probe aktualisiert.' : $detail);

	[$delete,$detail] = $insertId > 0
		? dbperm_query($db,"DELETE FROM `" . $probeTable . "` WHERE `id`=" . $insertId)
		: [false,'Kein Probe-Datensatz vorhanden.'];
	$tests[] = array('DELETE', $delete, $delete ? 'Probe geloescht.' : $detail);
} else {
	$tests[] = array('INSERT', false, 'Nicht getestet, weil CREATE fehlgeschlagen ist.');
	$tests[] = array('UPDATE', false, 'Nicht getestet, weil CREATE fehlgeschlagen ist.');
	$tests[] = array('DELETE', false, 'Nicht getestet, weil CREATE fehlgeschlagen ist.');
}

$criticalTables = array('session', 'spiel', 'matchreport', 'match_simulation_trace', 'core_player_development_run',
    'aufstellung','staff_center_task','forum_thread_read','forum_post','public_site_rate_limits','rmd_evolution_activity');

echo '<h1>DB-Rechte Diagnose</h1>';
echo '<p class="muted">Prueft, ob der aktuell verwendete MySQL-User die Rechte hat, die WebSoccer fuer Login, Simulation, Liveticker und Spielerentwicklung braucht.</p>';

echo '<div class="alert alert-info">';
echo '<strong>Konfig-Host:</strong> ' . escapeOutput($configuredHost) . '<br>';
echo '<strong>Konfig-Datenbank:</strong> ' . escapeOutput($configuredDatabase) . '<br>';
echo '<strong>Konfig-User:</strong> ' . escapeOutput($configuredUser) . '<br>';
echo '<strong>Datenbank:</strong> ' . escapeOutput($database) . '<br>';
echo '<strong>CURRENT_USER():</strong> ' . escapeOutput($currentUser) . '<br>';
echo '<strong>USER():</strong> ' . escapeOutput($loginUser);
echo '</div>';

echo '<div class="alert alert-warning">';
echo '<strong>STRATO-Hinweis:</strong> Normale STRATO-Datenbankuser koennen in phpMyAdmin keine GRANT-Befehle ausfuehren. ';
echo 'Wenn phpMyAdmin <code>#1044</code> beim GRANT meldet, ist das erwartbar und nicht der eigentliche Fix. ';
echo 'Pruefe stattdessen, ob diese Installation mit der richtigen STRATO-Datenbank verbunden ist und ob die Datenbank ihr Speicherlimit erreicht hat. ';
echo 'Bei vollem DB-Speicher kann STRATO Schreibzugriffe blockieren; dann erscheinen Fehler wie <code>INSERT command denied</code> auch bei Session, Matchreport, Trace und Spielerentwicklung.';
echo '</div>';

echo '<h3>Schreibtest</h3>';
echo '<table class="table table-striped table-condensed"><thead><tr><th>Recht</th><th>Status</th><th>Detail</th></tr></thead><tbody>';
foreach ($tests as $test) {
	dbperm_result($test[0], $test[1], $test[2]);
}
echo '</tbody></table>';

echo '<h3>Schreibrechte der betroffenen Spieltabellen</h3>';
echo '<p>SQL-Prüfungen ohne Datensätze zu ändern. Der tatsächlich vom Hoster verbrauchte Speicher ist im STRATO-Kundenbereich zu prüfen.</p>';
$size=dbperm_scalar($db,"SELECT ROUND(COALESCE(SUM(data_length+index_length),0)/1024/1024,1) FROM information_schema.tables WHERE table_schema=DATABASE()",'unbekannt');
echo '<p>Tabellengröße laut MariaDB: <strong>'.escapeOutput($size).' MiB</strong></p>';
echo '<table class="table table-striped"><thead><tr><th>Tabelle / Recht</th><th>Status</th><th>Detail</th></tr></thead><tbody>';
foreach (['aufstellung'=>'id','spiel'=>'id','staff_center_task'=>'team_id','forum_thread_read'=>'thread_id','forum_post'=>'id','public_site_rate_limits'=>'scope_key','rmd_evolution_activity'=>'name'] as $table=>$column) {
    foreach ([
        'INSERT'=>"INSERT INTO `$table` (`$column`) SELECT `$column` FROM `$table` WHERE 1=0",
        'UPDATE'=>"UPDATE `$table` SET `$column`=`$column` WHERE 1=0",
    ] as $right=>$sql) {
        [$passed,$detail]=dbperm_query($db,$sql);
        dbperm_result($table.' / '.$right,$passed,$passed?'Berechtigung vorhanden.':$detail);
    }
}
echo '</tbody></table>';

echo '<h3>Kritische Tabellen</h3>';
echo '<table class="table table-striped table-condensed"><thead><tr><th>Tabelle</th><th>Status</th><th>Detail</th></tr></thead><tbody>';
foreach ($criticalTables as $table) {
	$res = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
	$exists = $res && $res->num_rows > 0;
	if ($res) {
		$res->free();
	}
	dbperm_result($table, $exists, $exists ? 'vorhanden' : 'fehlt oder nicht sichtbar');
}
echo '</tbody></table>';

echo '<h3>SQL nur fuer echte MySQL-Admins</h3>';
echo '<p>Dieses SQL ist nur fuer Root-/Hoster-Adminuser gedacht. Auf STRATO Shared Hosting kann der normale phpMyAdmin-Login diese Rechte ueblicherweise nicht vergeben. Bei vollem DB-Speicher zuerst Speicher bereinigen oder Paket/Limit erhoehen.</p>';
echo '<pre style="white-space:pre-wrap">' . escapeOutput($grantSql) . '</pre>';

try { $grants = $db->connection->query('SHOW GRANTS FOR CURRENT_USER()'); }
catch (mysqli_sql_exception $error) { $grants=false; }
if ($grants) {
	echo '<h3>Aktuelle Grants</h3><pre style="white-space:pre-wrap">';
	while ($row = $grants->fetch_array(MYSQLI_NUM)) {
		echo escapeOutput($row[0]) . "\n";
	}
	echo '</pre>';
	$grants->free();
}
