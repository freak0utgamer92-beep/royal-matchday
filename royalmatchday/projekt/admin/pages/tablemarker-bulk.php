<?php
/******************************************************
 * Table marker bulk editor (target league).
 ******************************************************/

$mainTitle = getMessage('tablemarker_bulk_navlabel');
if (strpos((string) $mainTitle, '???') === 0 || $mainTitle === '') {
	$mainTitle = 'Tabellenmarkierung: Bulk-Zielliga';
}
echo '<h1>' . escapeOutput($mainTitle) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

$show = isset($_REQUEST['show']) ? (string) $_REQUEST['show'] : '';
$leagueId = isset($_REQUEST['league_id']) ? (int) $_REQUEST['league_id'] : 0;
$leagueScope = isset($_REQUEST['league_scope']) ? trim((string) $_REQUEST['league_scope']) : 'all';
if ($leagueScope !== 'all' && $leagueScope !== 'general' && $leagueScope !== 'youth' && $leagueScope !== 'u19') {
	$leagueScope = 'all';
}
if ($leagueScope === 'u19') {
	$leagueScope = 'youth';
}
if (!function_exists('tablemarkerBulkLooksYouthLeague')) {
	function tablemarkerBulkLooksYouthLeague(array $row) {
		$leagueName = trim((string) ($row['name'] ?? ''));
		$leagueNameLower = function_exists('mb_strtolower') ? mb_strtolower($leagueName, 'UTF-8') : strtolower($leagueName);
		$nameLooksYouth = (bool) preg_match('/\bjugend\b|\bu[\s\-]?(17|18|19|20|21|23)\b|a[\s\-]?junior|junioren|youth/u', $leagueNameLower);
		$u19Teams = isset($row['u19_teams']) ? (int) $row['u19_teams'] : 0;
		$firstTeams = isset($row['first_teams']) ? (int) $row['first_teams'] : 0;
		return $nameLooksYouth || ($u19Teams > 0 && $firstTeams === 0) || ($u19Teams >= max(3, $firstTeams * 2));
	}
}
if (!function_exists('tablemarkerBulkLoadYouthMappedLigas')) {
	/**
	 * Try to map youth_league rows to liga rows by land/name similarity.
	 * Returns liga-like rows: id, land, name, is_u19_league.
	 *
	 * @param DbConnection $db
	 * @return array<int,array<string,mixed>>
	 */
	function tablemarkerBulkLoadYouthMappedLigas(DbConnection $db) {
		$out = array();
		$sql = "SELECT DISTINCT L.id, L.land, YL.name AS name
			FROM youth_league YL
			INNER JOIN liga L
				ON LOWER(TRIM(COALESCE(L.land,''))) = LOWER(TRIM(COALESCE(YL.land,'')))
				AND (
					LOWER(TRIM(COALESCE(L.name,''))) = LOWER(TRIM(COALESCE(YL.name,'')))
					OR LOWER(COALESCE(L.name,'')) LIKE CONCAT('%', LOWER(COALESCE(YL.name,'')), '%')
					OR LOWER(COALESCE(YL.name,'')) LIKE CONCAT('%', LOWER(COALESCE(L.name,'')), '%')
				)
			ORDER BY L.land ASC, L.name ASC";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_array()) {
				$row['is_u19_league'] = 1;
				$out[] = $row;
			}
			if (method_exists($res, 'free')) {
				$res->free();
			}
		}
		return $out;
	}
}

$leagues = array();
$lres = @$db->connection->query(
	"SELECT L.id, L.land, L.name, COALESCE(L.is_reserve,0) AS liga_is_reserve,
		SUM(CASE WHEN LOWER(TRIM(COALESCE(V.team_type,''))) = 'u19' THEN 1 ELSE 0 END) AS u19_teams,
		SUM(CASE WHEN LOWER(TRIM(COALESCE(V.team_type,''))) = 'first' THEN 1 ELSE 0 END) AS first_teams
	FROM liga L
	LEFT JOIN verein V ON V.liga_id = L.id AND V.status = '1'
	GROUP BY L.id, L.land, L.name
	ORDER BY L.land ASC, L.name ASC"
);
if ($lres) {
	while ($row = $lres->fetch_array()) {
		$u19Teams = isset($row['u19_teams']) ? (int) $row['u19_teams'] : 0;
		$firstTeams = isset($row['first_teams']) ? (int) $row['first_teams'] : 0;
		$leagueName = trim((string) ($row['name'] ?? ''));
		$leagueNameLower = function_exists('mb_strtolower') ? mb_strtolower($leagueName, 'UTF-8') : strtolower($leagueName);
		$nameLooksYouth = (bool) preg_match('/\bjugend\b|\bu[\s\-]?(17|18|19|20|21|23)\b|a[\s\-]?junior|junioren|youth/u', $leagueNameLower);
		$isYouthLeague = $nameLooksYouth || ($u19Teams > 0 && $firstTeams === 0) || ($u19Teams >= max(3, $firstTeams * 2));
		if ($leagueScope === 'youth' && !$isYouthLeague) {
			continue;
		}
		if ($leagueScope === 'general' && $isYouthLeague) {
			continue;
		}
		$row['is_u19_league'] = $isYouthLeague ? 1 : 0;
		$leagues[] = $row;
	}
}
if ($lres && method_exists($lres, 'free')) {
	$lres->free();
}

// In Jugendligen scope, prefer mapping from youth_league names to liga IDs.
if ($leagueScope === 'youth') {
	$mappedYouthLeagues = tablemarkerBulkLoadYouthMappedLigas($db);
	if (count($mappedYouthLeagues)) {
		$leagues = $mappedYouthLeagues;
	}
}

if ($leagueId < 1 && count($leagues)) {
	$leagueId = (int) $leagues[0]['id'];
}

// Safety fallback: if the selected scope yields zero leagues, show leagues that already
// have table markers, so the UI remains usable.
if (!count($leagues)) {
	if ($leagueScope === 'youth') {
		$mapped = tablemarkerBulkLoadYouthMappedLigas($db);
		if (count($mapped)) {
			$leagues = $mapped;
		}
	}
}

if (!count($leagues)) {
	$fallback = @$db->connection->query(
		"SELECT DISTINCT L.id, L.land, L.name, COALESCE(L.is_reserve,0) AS liga_is_reserve
		FROM tabelle_markierung M
		INNER JOIN liga L ON L.id = M.liga_id
		ORDER BY L.land ASC, L.name ASC"
	);
	if ($fallback) {
		while ($row = $fallback->fetch_array()) {
			$row['is_u19_league'] = tablemarkerBulkLooksYouthLeague($row) ? 1 : 0;
			if ($leagueScope === 'youth' && (int) $row['is_u19_league'] !== 1) {
				continue;
			}
			$leagues[] = $row;
		}
		if (method_exists($fallback, 'free')) {
			$fallback->free();
		}
	}
}

// Keep currently selected league visible even if filtering would hide it.
if ($leagueId > 0) {
	$present = false;
	foreach ($leagues as $lgx) {
		if ((int) ($lgx['id'] ?? 0) === (int) $leagueId) {
			$present = true;
			break;
		}
	}
	if (!$present) {
		$selRes = $db->querySelect('id,land,name', 'liga', 'id = %d', $leagueId, 1);
		$sel = $selRes ? $selRes->fetch_array() : null;
		if ($selRes) { $selRes->free(); }
		if ($sel) {
			$sel['is_u19_league'] = tablemarkerBulkLooksYouthLeague($sel) ? 1 : 0;
			$leagues[] = $sel;
		}
	}
}

if ($show === 'bulk_save') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('validationerror_no_changes_as_demo'), '', true);
	} else {
		$selected = isset($_POST['marker_ids']) && is_array($_POST['marker_ids']) ? $_POST['marker_ids'] : array();
		$targetLeagueId = isset($_POST['target_league_id']) ? (int) $_POST['target_league_id'] : 0;
		$updated = 0;
		foreach ($selected as $idRaw) {
			$id = (int) $idRaw;
			if ($id < 1) {
				continue;
			}
			if ($targetLeagueId > 0) {
				$db->queryUpdate(array('target_league_id' => (string) $targetLeagueId), 'tabelle_markierung', 'id = %d', array($id));
			} else {
				$db->queryUpdate(array('target_league_id' => null), 'tabelle_markierung', 'id = %d', array($id));
			}
			$updated++;
		}
		$msg = getMessage('tablemarker_bulk_saved_fmt');
		if (strpos((string) $msg, '???') === 0 || $msg === '') {
			$msg = '%d Markierungen aktualisiert.';
		}
		echo createSuccessMessage(sprintf($msg, $updated), '', true);
	}
}

if ($show === 'bulk_clone_selected') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('validationerror_no_changes_as_demo'), '', true);
	} else {
		$selected = isset($_POST['clone_marker_ids']) && is_array($_POST['clone_marker_ids']) ? $_POST['clone_marker_ids'] : array();
		$selectedLeagues = isset($_POST['clone_league_ids']) && is_array($_POST['clone_league_ids']) ? $_POST['clone_league_ids'] : array();
		$copyTargetLeague = isset($_POST['clone_with_target']) ? 1 : 0;
		$replaceOthers = isset($_POST['clone_replace_others']) ? 1 : 0;
		$cloned = 0;
		$updated = 0;
		// Validation + execution happens below (with useful fallbacks and clearer errors).

		if (!count($selectedLeagues)) {
			echo createErrorMessage('Keine Zielligen ausgewählt.', 'Bitte mindestens eine Zielliga markieren und erneut speichern.', true);
		} elseif (!count($selected)) {
			echo createErrorMessage('Keine Markierungen ausgewählt.', 'Bitte mindestens eine Markierung anhaken (z. B. „Meister“) und erneut speichern.', true);
		} else {
			// Run clone/update with validated/fallback selections.
			$sourceRows = array();
			foreach ($selected as $idRaw) {
				$id = (int) $idRaw;
				if ($id < 1) {
					continue;
				}
				$r = $db->querySelect('id,bezeichnung,platz_von,platz_bis,farbe,target_league_id', 'tabelle_markierung', 'id = %d AND liga_id = %d', array($id, $leagueId), 1);
				$row = $r ? $r->fetch_array() : null;
				if ($r) { $r->free(); }
				if ($row) {
					$sourceRows[] = $row;
				}
			}
			$selectedLabels = array();
			foreach ($sourceRows as $sr) {
				$lbl = (string) ($sr['bezeichnung'] ?? '');
				if ($lbl !== '' && !in_array($lbl, $selectedLabels, true)) {
					$selectedLabels[] = $lbl;
				}
			}
			if (count($sourceRows)) {
				$seenTarget = array();
				foreach ($selectedLeagues as $targetLeagueRaw) {
					$targetLeagueId = (int) $targetLeagueRaw;
					if ($targetLeagueId < 1 || $targetLeagueId === $leagueId) {
						continue;
					}
					if (isset($seenTarget[$targetLeagueId])) {
						continue;
					}
					$seenTarget[$targetLeagueId] = true;
					foreach ($sourceRows as $src) {
						$bezeichnung = (string) ($src['bezeichnung'] ?? '');
						if ($bezeichnung === '') {
							continue;
						}
						$existingRes = $db->querySelect('id', 'tabelle_markierung', "liga_id = %d AND bezeichnung = '%s'", array($targetLeagueId, $bezeichnung), 1);
						$existing = $existingRes ? $existingRes->fetch_array() : null;
						if ($existingRes) { $existingRes->free(); }
						$data = array(
							'platz_von' => (string) (int) ($src['platz_von'] ?? 1),
							'platz_bis' => (string) (int) ($src['platz_bis'] ?? 1),
							'farbe' => (string) ($src['farbe'] ?? '#ffffff')
						);
						if ($copyTargetLeague) {
							$data['target_league_id'] = (string) (int) ($src['target_league_id'] ?? 0);
						}
						if ($existing && (int) ($existing['id'] ?? 0) > 0) {
							$db->queryUpdate($data, 'tabelle_markierung', 'id = %d', array((int) $existing['id']));
							$updated++;
						} else {
							$data['bezeichnung'] = $bezeichnung;
							$data['liga_id'] = (string) $targetLeagueId;
							if ($copyTargetLeague && !isset($data['target_league_id'])) {
								$data['target_league_id'] = '0';
							}
							$db->queryInsert($data, 'tabelle_markierung');
							$cloned++;
						}
					}

					// Optional cleanup: remove other marker types from target league
					// so only the selected bezeichnungen remain.
					if ($replaceOthers && count($selectedLabels)) {
						$esc = array();
						foreach ($selectedLabels as $lbl) {
							$esc[] = "'" . $db->connection->real_escape_string($lbl) . "'";
						}
						$inList = implode(',', $esc);
						@$db->connection->query(
							"DELETE FROM `tabelle_markierung`
							WHERE liga_id = " . (int) $targetLeagueId . "
								AND bezeichnung NOT IN (" . $inList . ")"
						);
					}
				}
			}
			echo createSuccessMessage('Auf ausgewählte Ligen angewendet: ' . $cloned . ' neu, ' . $updated . ' aktualisiert.', '', true);
		}
	}
}

$targetLeagues = array();
$tres = @$db->connection->query(
	"SELECT L.id, L.land, L.name, COALESCE(L.is_reserve,0) AS liga_is_reserve,
		SUM(CASE WHEN LOWER(TRIM(COALESCE(V.team_type,''))) = 'u19' THEN 1 ELSE 0 END) AS u19_teams,
		SUM(CASE WHEN LOWER(TRIM(COALESCE(V.team_type,''))) = 'first' THEN 1 ELSE 0 END) AS first_teams
	FROM liga L
	LEFT JOIN verein V ON V.liga_id = L.id AND V.status = '1'
	GROUP BY L.id, L.land, L.name
	ORDER BY L.land ASC, L.name ASC"
);
if ($tres) {
	while ($row = $tres->fetch_array()) {
		$u19Teams = isset($row['u19_teams']) ? (int) $row['u19_teams'] : 0;
		$firstTeams = isset($row['first_teams']) ? (int) $row['first_teams'] : 0;
		$leagueName = trim((string) ($row['name'] ?? ''));
		$leagueNameLower = function_exists('mb_strtolower') ? mb_strtolower($leagueName, 'UTF-8') : strtolower($leagueName);
		$nameLooksYouth = (bool) preg_match('/\bjugend\b|\bu[\s\-]?(17|18|19|20|21|23)\b|a[\s\-]?junior|junioren|youth/u', $leagueNameLower);
		$isYouthLeague = $nameLooksYouth || ($u19Teams > 0 && $firstTeams === 0) || ($u19Teams >= max(3, $firstTeams * 2));
		if ($leagueScope === 'youth' && !$isYouthLeague) {
			continue;
		}
		if ($leagueScope === 'general' && $isYouthLeague) {
			continue;
		}
		$row['is_u19_league'] = $isYouthLeague ? 1 : 0;
		$targetLeagues[] = $row;
	}
}
if ($tres && method_exists($tres, 'free')) {
	$tres->free();
}

if (!count($targetLeagues)) {
	if ($leagueScope === 'youth') {
		// In youth scope, first try mapped youth leagues, then already filtered leagues.
		$mappedTargets = tablemarkerBulkLoadYouthMappedLigas($db);
		if (count($mappedTargets)) {
			$targetLeagues = $mappedTargets;
		} else {
			$targetLeagues = $leagues;
		}
	} else {
		$fallbackTargets = $db->querySelect('id,land,name', 'liga', '1=1 ORDER BY land ASC, name ASC');
		if ($fallbackTargets) {
			while ($row = $fallbackTargets->fetch_array()) {
				$row['is_u19_league'] = tablemarkerBulkLooksYouthLeague($row) ? 1 : 0;
				$targetLeagues[] = $row;
			}
			$fallbackTargets->free();
		}
	}
}

// Final hard guard: in youth scope, target leagues must be youth leagues only.
if ($leagueScope === 'youth') {
	$targetLeaguesFiltered = tablemarkerBulkLoadYouthMappedLigas($db);
	if (!count($targetLeaguesFiltered)) {
		foreach ($targetLeagues as $tl) {
			if (tablemarkerBulkLooksYouthLeague((array) $tl)) {
				$targetLeaguesFiltered[] = $tl;
			}
		}
	}
	$targetLeagues = $targetLeaguesFiltered;
}

$markers = array();
if ($leagueId > 0) {
	$from = 'tabelle_markierung AS M LEFT JOIN liga AS TL ON TL.id = M.target_league_id';
	$res = $db->querySelect(
		'M.id, M.bezeichnung, M.platz_von, M.platz_bis, M.target_league_id, TL.land AS target_land, TL.name AS target_name',
		$from,
		'M.liga_id = %d ORDER BY M.platz_von ASC, M.id ASC',
		array($leagueId)
	);
	while ($row = $res->fetch_array()) {
		$markers[] = $row;
	}
	$res->free();
}

echo '<p class="muted">Mehrere Markierungen gleichzeitig auswählen und Zielliga gesammelt setzen. "Kein" entfernt die Zielliga aus den gewählten Markierungen.</p>';

echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="get" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<div class="mb-2">';
echo '<label class="control-label" for="league_scope"><strong>Bereich</strong></label>';
echo '<div class="controls">';
echo '<select class="form-select" id="league_scope" name="league_scope" onchange="this.form.submit()">';
echo '<option value="all"' . ($leagueScope === 'all' ? ' selected' : '') . '>Alle Ligen</option>';
echo '<option value="general"' . ($leagueScope === 'general' ? ' selected' : '') . '>Allgemeine Ligen</option>';
echo '<option value="youth"' . ($leagueScope === 'youth' ? ' selected' : '') . '>Jugendligen</option>';
echo '</select>';
echo '</div></div>';
echo '<div class="mb-2">';
echo '<label class="control-label" for="league_id"><strong>Liga</strong></label>';
echo '<div class="controls">';
echo '<select class="form-select" id="league_id" name="league_id" onchange="this.form.submit()">';
foreach ($leagues as $lg) {
	$id = (int) $lg['id'];
	$label = trim((string) ($lg['land'] ?? '')) . ' - ' . trim((string) ($lg['name'] ?? ''));
	echo '<option value="' . $id . '"' . (($id === $leagueId) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select>';
echo '</div></div></form>';

echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="post" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="show" value="bulk_save">';
echo '<input type="hidden" name="league_id" value="' . (int) $leagueId . '">';
echo '<input type="hidden" name="league_scope" value="' . escapeOutput($leagueScope) . '">';

echo '<div class="mb-2">';
echo '<label class="control-label" for="target_league_id"><strong>Zielliga für Auswahl</strong></label>';
echo '<div class="controls">';
echo '<select id="target_league_id" name="target_league_id">';
echo '<option value="0">Kein</option>';
foreach ($targetLeagues as $tl) {
	$id = (int) $tl['id'];
	$label = trim((string) ($tl['land'] ?? '')) . ' - ' . trim((string) ($tl['name'] ?? ''));
	echo '<option value="' . $id . '">' . escapeOutput($label) . '</option>';
}
echo '</select> ';
echo '<button type="submit" class="btn btn-primary">Für markierte anwenden</button>';
echo '</div></div>';

echo '<table class="table table-striped table-bordered">';
echo '<thead><tr>';
echo '<th style="width:40px;"><input type="checkbox" id="tm_bulk_all"></th>';
echo '<th>Bezeichnung</th><th>Platz</th><th>Aktuelle Zielliga</th>';
echo '</tr></thead><tbody>';
if (!count($markers)) {
	echo '<tr><td colspan="4" class="muted">Keine Tabellenmarkierungen für diese Liga.</td></tr>';
} else {
	foreach ($markers as $m) {
		$id = (int) ($m['id'] ?? 0);
		$fromRank = (int) ($m['platz_von'] ?? 0);
		$toRank = (int) ($m['platz_bis'] ?? 0);
		$currentTarget = trim((string) ($m['target_land'] ?? '') . ' - ' . (string) ($m['target_name'] ?? ''));
		if (!strlen(trim($currentTarget, " -"))) {
			$currentTarget = 'Kein';
		}
		echo '<tr>';
		echo '<td><input type="checkbox" class="tm_bulk_one" name="marker_ids[]" value="' . $id . '"></td>';
		echo '<td>' . escapeOutput((string) ($m['bezeichnung'] ?? '')) . '</td>';
		echo '<td>' . $fromRank . ' - ' . $toRank . '</td>';
		echo '<td>' . escapeOutput($currentTarget) . '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';
echo '</form>';

echo '<hr />';
echo '<h4>Markierung in ausgewählte Ligen anwenden</h4>';
echo '<p class="muted">Wähle z. B. "Meister" aus der aktuellen Liga und anschließend die Ziel-Ligen per Checkbox.</p>';
echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="post" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="show" value="bulk_clone_selected">';
echo '<input type="hidden" name="league_id" value="' . (int) $leagueId . '">';
echo '<input type="hidden" name="league_scope" value="' . escapeOutput($leagueScope) . '">';
echo '<div style="margin-bottom:8px;"><label><input type="checkbox" id="tm_clone_all"> Alle Markierungen auswählen</label></div>';
echo '<div style="max-height:180px;overflow:auto;border:1px solid #ddd;padding:8px;">';
if (!count($markers)) {
	echo '<div class="muted">Keine Tabellenmarkierungen für diese Liga.</div>';
} else {
	foreach ($markers as $m) {
		$id = (int) ($m['id'] ?? 0);
		$label = (string) ($m['bezeichnung'] ?? '');
		$fromRank = (int) ($m['platz_von'] ?? 0);
		$toRank = (int) ($m['platz_bis'] ?? 0);
		echo '<div><label><input type="checkbox" class="tm_clone_one" name="clone_marker_ids[]" value="' . $id . '"> ' . escapeOutput($label) . ' (' . $fromRank . '-' . $toRank . ')</label></div>';
	}
}
echo '</div>';
echo '<div style="margin:10px 0 8px 0;"><strong>Ziel-Ligen auswählen</strong></div>';
echo '<div style="max-height:220px;overflow:auto;border:1px solid #ddd;padding:8px;">';
echo '<div style="margin-bottom:6px;"><label><input type="checkbox" id="tm_clone_leagues_all"> Alle Ziel-Ligen auswählen</label></div>';
foreach ($targetLeagues as $lg) {
	$lid = (int) ($lg['id'] ?? 0);
	if ($lid < 1 || $lid === $leagueId) {
		continue;
	}
	$lname = trim((string) ($lg['land'] ?? '')) . ' - ' . trim((string) ($lg['name'] ?? ''));
	echo '<div><label><input type="checkbox" class="tm_clone_league_one" name="clone_league_ids[]" value="' . $lid . '"> ' . escapeOutput($lname) . '</label></div>';
}
echo '</div>';
echo '<div style="margin-top:8px;"><label><input type="checkbox" name="clone_with_target" value="1"> Zielliga-Feld ebenfalls mitkopieren</label></div>';
echo '<div style="margin-top:6px;"><label><input type="checkbox" name="clone_replace_others" value="1"> In Zielligen alle anderen Markierungen löschen (nur Auswahl behalten)</label></div>';
echo '<div class="form-actions" style="margin-top:10px;"><button type="submit" class="btn btn-primary">In ausgewählte Ligen übernehmen</button></div>';
echo '</form>';

echo '<script>
(function(){
	var all = document.getElementById("tm_bulk_all");
	if(!all) return;
	all.addEventListener("change", function(){
		var boxes = document.querySelectorAll(".tm_bulk_one");
		for (var i=0; i<boxes.length; i++) boxes[i].checked = all.checked;
	});
	var cloneAll = document.getElementById("tm_clone_all");
	if (cloneAll) {
		cloneAll.addEventListener("change", function(){
			var boxes2 = document.querySelectorAll(".tm_clone_one");
			for (var j=0; j<boxes2.length; j++) boxes2[j].checked = cloneAll.checked;
		});
	}
	var leaguesAll = document.getElementById("tm_clone_leagues_all");
	if (leaguesAll) {
		leaguesAll.addEventListener("change", function(){
			var boxes3 = document.querySelectorAll(".tm_clone_league_one");
			for (var k=0; k<boxes3.length; k++) boxes3[k].checked = leaguesAll.checked;
		});
	}
})();
</script>';

