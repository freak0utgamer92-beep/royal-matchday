<?php
/******************************************************
 * Admin: Pokal-Diagnose (Duplikate / Phantom-Paarungen).
 * Optional: sicheres Entfernen exakter Duplikat-Paarungen (alle offen).
 ******************************************************/

$page = isset($adminpage['cup-match-diagnostics']) ? json_decode($adminpage['cup-match-diagnostics'], true) : array('permissionrole' => 'r_spiele');
if (!is_array($page)) {
	$page = array('permissionrole' => 'r_spiele');
}
if (!isset($page['permissionrole'])) {
	$page['permissionrole'] = 'r_spiele';
}

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

$mysqli = $db->connection;
if (!$mysqli instanceof mysqli) {
	throw new Exception('Database connection unavailable.');
}

$whereOpen = "(M.berechnet IS NULL OR M.berechnet = '' OR M.berechnet = '0')";
$whereCup = "M.spieltyp = 'Pokalspiel' AND COALESCE(TRIM(M.pokalname), '') <> '' AND COALESCE(TRIM(M.pokalrunde), '') <> ''";

$sqlHomeMulti = "SELECT M.saison_id AS saison_id, MAX(SA.name) AS saison_name, TRIM(M.pokalname) AS cup_name, TRIM(M.pokalrunde) AS round_name,\n"
	. "M.home_verein AS team_id, MAX(VH.name) AS team_name, COUNT(*) AS match_count, GROUP_CONCAT(M.id ORDER BY M.id SEPARATOR ',') AS match_ids\n"
	. "FROM spiel M\n"
	. "INNER JOIN verein VH ON VH.id = M.home_verein\n"
	. "LEFT JOIN saison SA ON SA.id = M.saison_id\n"
	. "WHERE $whereCup AND $whereOpen AND M.home_verein > 0\n"
	. "GROUP BY M.saison_id, TRIM(M.pokalname), TRIM(M.pokalrunde), M.home_verein\n"
	. "HAVING COUNT(*) > 1\n"
	. "ORDER BY match_count DESC, cup_name ASC, round_name ASC";

$sqlGuestMulti = "SELECT M.saison_id AS saison_id, MAX(SA.name) AS saison_name, TRIM(M.pokalname) AS cup_name, TRIM(M.pokalrunde) AS round_name,\n"
	. "M.gast_verein AS team_id, MAX(VG.name) AS team_name, COUNT(*) AS match_count, GROUP_CONCAT(M.id ORDER BY M.id SEPARATOR ',') AS match_ids\n"
	. "FROM spiel M\n"
	. "INNER JOIN verein VG ON VG.id = M.gast_verein\n"
	. "LEFT JOIN saison SA ON SA.id = M.saison_id\n"
	. "WHERE $whereCup AND $whereOpen AND M.gast_verein > 0\n"
	. "GROUP BY M.saison_id, TRIM(M.pokalname), TRIM(M.pokalrunde), M.gast_verein\n"
	. "HAVING COUNT(*) > 1\n"
	. "ORDER BY match_count DESC, cup_name ASC, round_name ASC";

if (!function_exists('cup_match_diagnostics_fetch_all')) {
	function cup_match_diagnostics_fetch_all(mysqli $mysqli, $sql) {
		$rows = array();
		$res = $mysqli->query($sql);
		if ($res === false) {
			throw new Exception($mysqli->error);
		}
		while ($row = $res->fetch_assoc()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}
}

if (!function_exists('cup_match_diagnostics_edit_match_url')) {
	function cup_match_diagnostics_edit_match_url($matchId) {
		return 'index.php?site=manage&amp;entity=match&amp;show=edit&amp;id=' . (int) $matchId;
	}
}

if (!function_exists('cup_match_diagnostics_render_table')) {
	function cup_match_diagnostics_render_table(array $rows, array $columns) {
		if (!count($rows)) {
			echo '<p class="text-muted small">' . escapeOutput(getMessage('cup_match_diagnostics_none')) . '</p>';
			return;
		}
		echo '<div class="table-responsive"><table class="table table-striped table-sm align-middle"><thead><tr>';
		foreach ($columns as $col) {
			echo '<th>' . escapeOutput($col['label']) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ($rows as $row) {
			echo '<tr>';
			foreach ($columns as $col) {
				$key = $col['key'];
				$val = isset($row[$key]) ? $row[$key] : '';
				if (!empty($col['ids']) && strlen((string) $val)) {
					$parts = preg_split('/\s*,\s*/', (string) $val, -1, PREG_SPLIT_NO_EMPTY);
					$links = array();
					foreach ($parts as $pid) {
						$mid = (int) $pid;
						if ($mid < 1) {
							continue;
						}
						$links[] = '<a href="' . cup_match_diagnostics_edit_match_url($mid) . '">' . $mid . '</a>';
					}
					echo '<td>' . implode(', ', $links) . '</td>';
				} else {
					echo '<td>' . escapeOutput((string) $val) . '</td>';
				}
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
}

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['cup_diag_action']) && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne die Diagnose und bestätige die gewünschte Aktion dort.',true);
 return;
}

$cup_diag_flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cup_diag_action']) && (string) $_POST['cup_diag_action'] === 'dedupe_open_identical') {
	if (!empty($admin['r_demo'])) {
		$cup_diag_flash = array('type' => 'danger', 'text' => getMessage('cup_match_diagnostics_demo_blocked'));
	} elseif (empty($_POST['cup_diag_confirm'])) {
		$cup_diag_flash = array('type' => 'warning', 'text' => getMessage('cup_match_diagnostics_confirm_required'));
	} else {
		$sqlDupOpen = "SELECT saison_id, TRIM(pokalname) AS pn, TRIM(pokalrunde) AS pr, home_verein, gast_verein,\n"
			. "COUNT(*) AS cnt, SUM(CASE WHEN berechnet = '1' THEN 1 ELSE 0 END) AS played_cnt,\n"
			. "GROUP_CONCAT(id ORDER BY id ASC SEPARATOR ',') AS ids\n"
			. "FROM spiel\n"
			. "WHERE spieltyp = 'Pokalspiel'\n"
			. "AND home_verein > 0 AND gast_verein > 0\n"
			. "AND TRIM(COALESCE(pokalname, '')) <> '' AND TRIM(COALESCE(pokalrunde, '')) <> ''\n"
			. "GROUP BY saison_id, TRIM(pokalname), TRIM(pokalrunde), home_verein, gast_verein\n"
			. "HAVING cnt > 1 AND played_cnt = 0";
		$resDup = $mysqli->query($sqlDupOpen);
		if ($resDup === false) {
			throw new Exception($mysqli->error);
		}
		$deleted = 0;
		$groups = 0;
		$mysqli->begin_transaction();
		try {
			while ($row = $resDup->fetch_assoc()) {
				$ids = array_map('intval', preg_split('/,/', (string) ($row['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY));
				$ids = array_values(array_unique(array_filter($ids, function ($x) {
					return $x > 0;
				})));
				if (count($ids) < 2) {
					continue;
				}
				$groups++;
				$keepId = min($ids);
				foreach ($ids as $mid) {
					if ($mid === $keepId) {
						continue;
					}
					$db->queryDelete('spiel', 'id = %d', $mid);
					$deleted++;
				}
			}
			$resDup->free();
			$resDup = null;
			$mysqli->commit();
			$cup_diag_flash = array('type' => 'success', 'text' => getMessage('cup_match_diagnostics_flash_deleted', array($deleted, $groups)));
		} catch (Throwable $e) {
			$mysqli->rollback();
			if (isset($resDup) && $resDup instanceof mysqli_result) {
				$resDup->free();
			}
			throw $e;
		}
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cup_diag_action']) && (string) $_POST['cup_diag_action'] === 'phantom_keep_minid_per_team') {
	if (!empty($admin['r_demo'])) {
		$cup_diag_flash = array('type' => 'danger', 'text' => getMessage('cup_match_diagnostics_demo_blocked'));
	} elseif (empty($_POST['cup_diag_phantom_confirm'])) {
		$cup_diag_flash = array('type' => 'warning', 'text' => getMessage('cup_match_diagnostics_phantom_confirm_required'));
	} else {
		$rowsH = cup_match_diagnostics_fetch_all($mysqli, $sqlHomeMulti);
		$rowsG = cup_match_diagnostics_fetch_all($mysqli, $sqlGuestMulti);
		$keySet = array();
		foreach (array($rowsH, $rowsG) as $block) {
			foreach ($block as $r) {
				$sid = (int) ($r['saison_id'] ?? 0);
				$cup = trim((string) ($r['cup_name'] ?? ''));
				$rnd = trim((string) ($r['round_name'] ?? ''));
				$tid = (int) ($r['team_id'] ?? 0);
				if ($sid < 1 || $cup === '' || $rnd === '' || $tid < 1) {
					continue;
				}
				$keySet[$sid . "\x1e" . $cup . "\x1e" . $rnd . "\x1e" . $tid] = array('saison_id' => $sid, 'cup' => $cup, 'rnd' => $rnd, 'team_id' => $tid);
			}
		}
		$deleted = 0;
		$groups = 0;
		$mysqli->begin_transaction();
		try {
			foreach ($keySet as $meta) {
				$sid = (int) $meta['saison_id'];
				$tid = (int) $meta['team_id'];
				$cup = $meta['cup'];
				$rnd = $meta['rnd'];
				$ec = $mysqli->real_escape_string($cup);
				$er = $mysqli->real_escape_string($rnd);
				$sqlIds = 'SELECT id FROM spiel WHERE saison_id = ' . $sid
					. " AND spieltyp = 'Pokalspiel'"
					. " AND TRIM(COALESCE(pokalname,'')) = '" . $ec . "'"
					. " AND TRIM(COALESCE(pokalrunde,'')) = '" . $er . "'"
					. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
					. ' AND home_verein > 0 AND gast_verein > 0'
					. ' AND (home_verein = ' . $tid . ' OR gast_verein = ' . $tid . ')'
					. ' ORDER BY datum ASC, id ASC';
				$res = $mysqli->query($sqlIds);
				if ($res === false) {
					throw new Exception($mysqli->error);
				}
				$ids = array();
				while ($row = $res->fetch_assoc()) {
					$mid = (int) ($row['id'] ?? 0);
					if ($mid > 0) {
						$ids[] = $mid;
					}
				}
				$res->free();
				if (count($ids) < 2) {
					continue;
				}
				$groups++;
				$keepId = (int) $ids[0];
				for ($i = 1; $i < count($ids); $i++) {
					$delId = (int) $ids[$i];
					if ($delId < 1 || $delId === $keepId) {
						continue;
					}
					$db->queryDelete('spiel', 'id = %d', $delId);
					$deleted++;
				}
			}
			$mysqli->commit();
			$cup_diag_flash = array('type' => 'success', 'text' => getMessage('cup_match_diagnostics_phantom_flash', array($deleted, $groups)));
		} catch (Throwable $e) {
			$mysqli->rollback();
			throw $e;
		}
	}
}

echo '<h1>' . escapeOutput(getMessage('cup_match_diagnostics_title')) . '</h1>';
echo '<p class="text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_intro')) . '</p>';

if (is_array($cup_diag_flash) && isset($cup_diag_flash['type'], $cup_diag_flash['text'])) {
	$cls = 'alert-info';
	if ($cup_diag_flash['type'] === 'success') {
		$cls = 'alert-success';
	} elseif ($cup_diag_flash['type'] === 'warning') {
		$cls = 'alert-warning';
	} elseif ($cup_diag_flash['type'] === 'danger') {
		$cls = 'alert-danger';
	}
	echo '<div class="alert ' . escapeOutput($cls) . '">' . escapeOutput($cup_diag_flash['text']) . '</div>';
}

echo '<div class="alert alert-secondary">';
echo '<a class="btn btn-sm btn-primary" href="index.php?site=fix-cup-matches">' . escapeOutput(getMessage('fix-cup-matches_navlabel')) . '</a> ';
echo '<a class="btn btn-sm btn-outline-secondary ms-1" href="index.php?site=spiel-cup-schema-diagnostics">' . escapeOutput(getMessage('spiel-cup-schema-diagnostics_navlabel')) . '</a>';
echo '<span class="small ms-2">' . escapeOutput(getMessage('cup_match_diagnostics_repair_hint')) . '</span>';
echo '</div>';

echo '<div class="alert alert-warning">';
echo '<p class="mb-2 small">' . escapeOutput(getMessage('cup_match_diagnostics_three_kinds')) . '</p>';
echo '<form method="post" action="index.php?site=cup-match-diagnostics" class="row g-2 align-items-end">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="cup_diag_action" value="dedupe_open_identical" />';
echo '<div class="col-12 col-md-auto">';
echo '<div class="form-check">';
echo '<input class="form-check-input" type="checkbox" name="cup_diag_confirm" value="1" id="cup_diag_confirm" />';
echo '<label class="form-check-label small" for="cup_diag_confirm">' . escapeOutput(getMessage('cup_match_diagnostics_dedupe_confirm_label')) . '</label>';
echo '</div></div>';
echo '<div class="col-12 col-md-auto">';
echo '<button type="submit" class="btn btn-sm btn-danger">' . escapeOutput(getMessage('cup_match_diagnostics_dedupe_btn')) . '</button>';
echo '</div>';
echo '<div class="col-12"><p class="small text-muted mb-0">' . escapeOutput(getMessage('cup_match_diagnostics_dedupe_help')) . '</p></div>';
echo '</form></div>';

echo '<div class="alert alert-danger">';
echo '<p class="mb-2 small">' . escapeOutput(getMessage('cup_match_diagnostics_phantom_intro')) . '</p>';
echo '<form method="post" action="index.php?site=cup-match-diagnostics" class="row g-2 align-items-end">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="cup_diag_action" value="phantom_keep_minid_per_team" />';
echo '<div class="col-12 col-md-auto">';
echo '<div class="form-check">';
echo '<input class="form-check-input" type="checkbox" name="cup_diag_phantom_confirm" value="1" id="cup_diag_phantom_confirm" />';
echo '<label class="form-check-label small" for="cup_diag_phantom_confirm">' . escapeOutput(getMessage('cup_match_diagnostics_phantom_confirm_label')) . '</label>';
echo '</div></div>';
echo '<div class="col-12 col-md-auto">';
echo '<button type="submit" class="btn btn-sm btn-warning">' . escapeOutput(getMessage('cup_match_diagnostics_phantom_btn')) . '</button>';
echo '</div>';
echo '<div class="col-12"><p class="small mb-0">' . escapeOutput(getMessage('cup_match_diagnostics_phantom_help')) . '</p></div>';
echo '</form></div>';

echo '<div class="alert alert-info">';
echo '<p class="mb-1 small"><strong>' . escapeOutput(getMessage('cup_match_diagnostics_expectations_title')) . '</strong></p>';
echo '<p class="mb-1 small">' . escapeOutput(getMessage('cup_match_diagnostics_expectations_purge7')) . '</p>';
echo '<p class="mb-0 small">' . escapeOutput(getMessage('cup_match_diagnostics_expectations_red')) . '</p>';
echo '</div>';

// --- A: same team HOME more than once (open), same cup + round + season
$rowsHome = cup_match_diagnostics_fetch_all($mysqli, $sqlHomeMulti);

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_home')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_home_help')) . '</p>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_home_fixhint')) . '</p>';
cup_match_diagnostics_render_table($rowsHome, array(
	array('key' => 'saison_id', 'label' => getMessage('cup_match_diagnostics_col_saison_id')),
	array('key' => 'saison_name', 'label' => getMessage('entity_season_name')),
	array('key' => 'cup_name', 'label' => getMessage('entity_match_pokalname')),
	array('key' => 'round_name', 'label' => getMessage('entity_match_pokalrunde')),
	array('key' => 'team_name', 'label' => getMessage('cup_match_diagnostics_col_team')),
	array('key' => 'team_id', 'label' => getMessage('cup_match_diagnostics_col_team_id')),
	array('key' => 'match_count', 'label' => getMessage('cup_match_diagnostics_col_rows')),
	array('key' => 'match_ids', 'label' => getMessage('cup_match_diagnostics_col_match_ids'), 'ids' => true),
));

// --- B: same team GUEST more than once (open), same cup + round + season
$rowsGuest = cup_match_diagnostics_fetch_all($mysqli, $sqlGuestMulti);

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_guest')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_guest_help')) . '</p>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_multi_guest_fixhint')) . '</p>';
cup_match_diagnostics_render_table($rowsGuest, array(
	array('key' => 'saison_id', 'label' => getMessage('cup_match_diagnostics_col_saison_id')),
	array('key' => 'saison_name', 'label' => getMessage('entity_season_name')),
	array('key' => 'cup_name', 'label' => getMessage('entity_match_pokalname')),
	array('key' => 'round_name', 'label' => getMessage('entity_match_pokalrunde')),
	array('key' => 'team_name', 'label' => getMessage('cup_match_diagnostics_col_team')),
	array('key' => 'team_id', 'label' => getMessage('cup_match_diagnostics_col_team_id')),
	array('key' => 'match_count', 'label' => getMessage('cup_match_diagnostics_col_rows')),
	array('key' => 'match_ids', 'label' => getMessage('cup_match_diagnostics_col_match_ids'), 'ids' => true),
));

// --- C: identical pairing duplicated (home+gast+cup+round+season), any simulation state
$sqlDupPair = "SELECT M.saison_id AS saison_id, MAX(SA.name) AS saison_name, TRIM(M.pokalname) AS cup_name, TRIM(M.pokalrunde) AS round_name,\n"
	. "M.home_verein AS home_id, MAX(VH.name) AS home_name, M.gast_verein AS guest_id, MAX(VG.name) AS guest_name,\n"
	. "COUNT(*) AS match_count, GROUP_CONCAT(M.id ORDER BY M.id SEPARATOR ',') AS match_ids\n"
	. "FROM spiel M\n"
	. "INNER JOIN verein VH ON VH.id = M.home_verein\n"
	. "INNER JOIN verein VG ON VG.id = M.gast_verein\n"
	. "LEFT JOIN saison SA ON SA.id = M.saison_id\n"
	. "WHERE M.spieltyp = 'Pokalspiel' AND COALESCE(TRIM(M.pokalname), '') <> '' AND COALESCE(TRIM(M.pokalrunde), '') <> ''\n"
	. "AND M.home_verein > 0 AND M.gast_verein > 0\n"
	. "GROUP BY M.saison_id, TRIM(M.pokalname), TRIM(M.pokalrunde), M.home_verein, M.gast_verein\n"
	. "HAVING COUNT(*) > 1\n"
	. "ORDER BY match_count DESC";

$rowsDupPair = cup_match_diagnostics_fetch_all($mysqli, $sqlDupPair);

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('cup_match_diagnostics_section_dup_pair')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_dup_pair_help')) . '</p>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_dup_pair_dedupe_hint')) . '</p>';
cup_match_diagnostics_render_table($rowsDupPair, array(
	array('key' => 'saison_id', 'label' => getMessage('cup_match_diagnostics_col_saison_id')),
	array('key' => 'saison_name', 'label' => getMessage('entity_season_name')),
	array('key' => 'cup_name', 'label' => getMessage('entity_match_pokalname')),
	array('key' => 'round_name', 'label' => getMessage('entity_match_pokalrunde')),
	array('key' => 'home_name', 'label' => getMessage('entity_match_home_verein')),
	array('key' => 'guest_name', 'label' => getMessage('entity_match_gast_verein')),
	array('key' => 'match_count', 'label' => getMessage('cup_match_diagnostics_col_rows')),
	array('key' => 'match_ids', 'label' => getMessage('cup_match_diagnostics_col_match_ids'), 'ids' => true),
));

// --- D: open cup rows with missing opponent (blocks routing / Freilos)
$sqlIncomplete = "SELECT M.id, M.saison_id, SA.name AS saison_name, TRIM(M.pokalname) AS cup_name, TRIM(M.pokalrunde) AS round_name,\n"
	. "M.home_verein, M.gast_verein, M.datum\n"
	. "FROM spiel M\n"
	. "LEFT JOIN saison SA ON SA.id = M.saison_id\n"
	. "WHERE M.spieltyp = 'Pokalspiel' AND COALESCE(TRIM(M.pokalname), '') <> ''\n"
	. "AND M.id > 0 AND M.saison_id > 0\n"
	. "AND $whereOpen AND (M.home_verein < 1 OR M.gast_verein < 1)\n"
	. "ORDER BY M.saison_id ASC, M.id ASC\n"
	. "LIMIT 400";

$rowsIncomplete = cup_match_diagnostics_fetch_all($mysqli, $sqlIncomplete);
$rowsIncomplete = array_values(array_filter($rowsIncomplete, function ($r) {
	return (int) ($r['id'] ?? 0) > 0;
}));

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('cup_match_diagnostics_section_incomplete')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('cup_match_diagnostics_section_incomplete_help')) . '</p>';
if (!count($rowsIncomplete)) {
	echo '<p class="text-muted small">' . escapeOutput(getMessage('cup_match_diagnostics_none')) . '</p>';
} else {
	echo '<div class="table-responsive"><table class="table table-striped table-sm align-middle"><thead><tr>';
	echo '<th>ID</th><th>' . escapeOutput(getMessage('cup_match_diagnostics_col_saison_id')) . '</th><th>' . escapeOutput(getMessage('entity_season_name')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('entity_match_pokalname')) . '</th><th>' . escapeOutput(getMessage('entity_match_pokalrunde')) . '</th>';
	echo '<th>home_verein</th><th>gast_verein</th><th>' . escapeOutput(getMessage('entity_match_datum')) . '</th><th></th>';
	echo '</tr></thead><tbody>';
	foreach ($rowsIncomplete as $r) {
		$mid = (int) ($r['id'] ?? 0);
		if ($mid < 1) {
			continue;
		}
		echo '<tr>';
		echo '<td><a href="' . cup_match_diagnostics_edit_match_url($mid) . '">' . $mid . '</a></td>';
		echo '<td>' . (int) ($r['saison_id'] ?? 0) . '</td>';
		echo '<td>' . escapeOutput((string) ($r['saison_name'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($r['cup_name'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($r['round_name'] ?? '')) . '</td>';
		echo '<td>' . (int) ($r['home_verein'] ?? 0) . '</td>';
		echo '<td>' . (int) ($r['gast_verein'] ?? 0) . '</td>';
		echo '<td>' . escapeOutput((string) ($r['datum'] ?? '')) . '</td>';
		echo '<td><a class="btn btn-sm btn-outline-secondary" href="' . cup_match_diagnostics_edit_match_url($mid) . '">' . escapeOutput(getMessage('manage_edit')) . '</a></td>';
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

echo '<p class="small text-muted mt-3">' . escapeOutput(getMessage('cup_match_diagnostics_footnote')) . '</p>';
