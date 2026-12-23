<?php

echo '<h1>Trainingslager – Normalisieren</h1>';

if (empty($admin) || ((!$admin['r_admin']) && (!$admin['r_demo']))) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('TrainingcampsDataService')) {
	require_once(dirname(__FILE__) . '/../../classes/services/TrainingcampsDataService.class.php');
}

TrainingcampsDataService::ensureSchema($db);

$flash = '';
$teamId = isset($_REQUEST['team_id']) ? (int) $_REQUEST['team_id'] : 0;
$legacyPreview = array();

if (!function_exists('tcampDurationScaleAdmin')) {
	function tcampDurationScaleAdmin($days) {
		$days = max(1, (int) $days);
		$scaleMin = (int) getConfig('trainingcamp_duration_scale_min_pct', 90);
		$scaleMax = (int) getConfig('trainingcamp_duration_scale_max_pct', 120);
		$minDays = (int) getConfig('trainingcamp_min_days', 3);
		$maxDays = (int) getConfig('trainingcamp_max_days', 5);
		$ratio = ($maxDays > $minDays) ? ((float) ($days - $minDays) / (float) ($maxDays - $minDays)) : 1.0;
		$ratio = max(0.0, min(1.0, $ratio));
		$scalePct = (float) $scaleMin + ((float) ($scaleMax - $scaleMin) * $ratio);
		return max(0.1, min(3.0, $scalePct / 100.0));
	}
}
if (!function_exists('tcampStrengthBandByMvAdmin')) {
	function tcampStrengthBandByMvAdmin($mv, $fallbackStrength = 0) {
		$mv = max(0, (int) $mv);
		if ($mv < 1) {
			$per = (int) getConfig('transfermarket_value_per_strength', 10000);
			$st = max(1, (int) round($fallbackStrength));
			$mv = max(1, $st * max(1, $per));
		}
		$tiers = array(
			array(0, 250000, 1, 18),
			array(250000, 1000000, 15, 28),
			array(1000000, 2000000, 25, 38),
			array(2000000, 5000000, 35, 48),
			array(5000000, 10000000, 40, 52),
			array(10000000, 25000000, 50, 60),
			array(25000000, 50000000, 58, 68),
			array(50000000, 100000000, 65, 78),
			array(100000000, 150000000, 75, 85),
			array(150000000, 200000000, 85, 90),
			array(200000000, 250000001, 90, 95),
		);
		$last = $tiers[count($tiers) - 1];
		foreach ($tiers as $t) {
			if ($mv >= (int) $t[0] && $mv < (int) $t[1]) {
				return array((int) $t[2], (int) $t[3]);
			}
			$last = $t;
		}
		return array((int) $last[2], (int) $last[3]);
	}
}

if (!empty($_POST['tcamp_admin_normalize']) && empty($admin['r_demo'])) {
	$teamId = isset($_POST['team_id']) ? (int) $_POST['team_id'] : 0;
	if ($teamId > 0) {
		$hist = TrainingcampsDataService::getLastCompletedHistory($db, $teamId);
		if ($hist && !empty($hist['id'])) {
			$hid = (int) $hist['id'];
			// Normalize values for older camps that (wrongly) applied base effects per day.
			$start = (int) ($hist['datum_start'] ?? 0);
			$end = (int) ($hist['datum_ende'] ?? 0);
			$days = 1;
			if ($start > 0 && $end > $start) {
				$days = max(1, (int) round(($end - $start) / 86400));
			}
			$durationScale = tcampDurationScaleAdmin($days);

			// Effects: prefer stored in history; fallback to trainingslager table.
			$effS = (float) ($hist['effect_strength'] ?? 0);
			$effT = (float) ($hist['effect_strength_technique'] ?? 0);
			$effK = (float) ($hist['effect_strength_stamina'] ?? 0);
			$effF = (float) ($hist['effect_strength_freshness'] ?? 0);
			$effZ = (float) ($hist['effect_strength_satisfaction'] ?? 0);
			if ($effS == 0.0 && !empty($hist['lager_id'])) {
				$cid = (int) $hist['lager_id'];
				$cr = $db->querySelect('p_staerke, p_technik, p_kondition, p_frische, p_zufriedenheit', 'trainingslager', 'id = %d', $cid, 1);
				$c = $cr->fetch_array();
				$cr->free();
				if ($c) {
					$effS = (float) ($c['p_staerke'] ?? 0);
					$effT = (float) ($c['p_technik'] ?? 0);
					$effK = (float) ($c['p_kondition'] ?? 0);
					$effF = (float) ($c['p_frische'] ?? 0);
					$effZ = (float) ($c['p_zufriedenheit'] ?? 0);
				}
			}

			// Overboost equals extra (days-1) base applications.
			$factor = max(0, $days - 1) * $durationScale;
			$overS = $effS * $factor;
			$overT = $effT * $factor;
			$overK = $effK * $factor;
			$overF = $effF * $factor;
			$overZ = $effZ * $factor;

			$adjusted = 0;
			foreach (($hist['players'] ?? array()) as $p) {
				$pid = (int) ($p['player_id'] ?? 0);
				if ($pid < 1) continue;

				$r = $db->querySelect('w_staerke, w_technik, w_kondition, w_frische, w_zufriedenheit, marktwert', 'spieler', 'id = %d AND verein_id = %d', array($pid, $teamId), 1);
				$row = $r->fetch_array();
				$r->free();
				if (!$row) continue;

				$upd = array();
				$upd['w_staerke'] = (string) max(1, min(100, (float) $row['w_staerke'] - $overS));
				$upd['w_technik'] = (string) max(1, min(100, (float) $row['w_technik'] - $overT));
				$upd['w_kondition'] = (string) max(1, min(100, (float) $row['w_kondition'] - $overK));
				$upd['w_frische'] = (string) max(1, min(100, (float) $row['w_frische'] - $overF));
				$upd['w_zufriedenheit'] = (string) max(1, min(100, (float) $row['w_zufriedenheit'] - $overZ));
				$db->queryUpdate($upd, 'spieler', 'id = %d AND verein_id = %d', array($pid, $teamId));
				$adjusted++;

				// Keep history "after" aligned for UI pages.
				$db->queryUpdate(array(
					'strength_after' => (int) round((float) $upd['w_staerke']),
					'marketvalue_after' => (int) ($row['marktwert'] ?? 0),
				), 'trainingcamp_history_player', 'history_id = %d AND player_id = %d', array($hid, $pid));
			}
			$flash = '<p class="alert alert-success">Normalisierung ausgefuehrt. (' . (int) $adjusted . ' Spieler angepasst; Basis-Effekte nicht mehr pro Tag.)</p>';
		} else {
			$flash = '<p class="alert alert-warning">Kein abgeschlossenes Trainingslager mit History gefunden.</p>';
		}
	}
}

if (!empty($_POST['tcamp_admin_normalize_legacy']) && empty($admin['r_demo'])) {
	$teamId = isset($_POST['team_id']) ? (int) $_POST['team_id'] : 0;
	$campId = isset($_POST['legacy_camp_id']) ? (int) $_POST['legacy_camp_id'] : 0;
	$days = isset($_POST['legacy_days']) ? (int) $_POST['legacy_days'] : (int) getConfig('trainingcamp_max_days', 5);
	if ($teamId > 0 && $campId > 0) {
		$campRes = $db->querySelect('p_staerke, p_technik, p_kondition, p_frische, p_zufriedenheit, name', 'trainingslager', 'id = %d', $campId, 1);
		$camp = $campRes->fetch_array();
		$campRes->free();
		if ($camp) {
			$durationScale = tcampDurationScaleAdmin($days);
			$factor = max(0, $days - 1) * $durationScale;
			$overS = (float) ($camp['p_staerke'] ?? 0) * $factor;
			$overT = (float) ($camp['p_technik'] ?? 0) * $factor;
			$overK = (float) ($camp['p_kondition'] ?? 0) * $factor;
			$overF = (float) ($camp['p_frische'] ?? 0) * $factor;
			$overZ = (float) ($camp['p_zufriedenheit'] ?? 0) * $factor;

			$pres = $db->querySelect('id, marktwert, w_staerke, w_technik, w_kondition, w_frische, w_zufriedenheit', 'spieler', 'verein_id = %d AND status = \'1\'', $teamId);
			$adjusted = 0;
			while ($p = $pres->fetch_array()) {
				$pid = (int) ($p['id'] ?? 0);
				if ($pid < 1) continue;
				$band = tcampStrengthBandByMvAdmin((int) ($p['marktwert'] ?? 0), (float) ($p['w_staerke'] ?? 0));
				$bandMin = (int) $band[0];
				$bandMax = (int) $band[1];
				$upd = array(
					'w_staerke' => (string) max($bandMin, min($bandMax, (float) $p['w_staerke'] - $overS)),
					'w_technik' => (string) max(1, min(100, (float) $p['w_technik'] - $overT)),
					'w_kondition' => (string) max(1, min(100, (float) $p['w_kondition'] - $overK)),
					'w_frische' => (string) max(1, min(100, (float) $p['w_frische'] - $overF)),
					'w_zufriedenheit' => (string) max(1, min(100, (float) $p['w_zufriedenheit'] - $overZ)),
				);
				$db->queryUpdate($upd, 'spieler', 'id = %d AND verein_id = %d', array($pid, $teamId));
				$adjusted++;
			}
			$pres->free();
			$flash = '<p class="alert alert-success">Legacy-Normalisierung ausgefuehrt (' . (int) $adjusted . ' Spieler). Camp: ' . escapeOutput((string) ($camp['name'] ?? '')) . ', Tage: ' . (int) $days . '.</p>';
		} else {
			$flash = '<p class="alert alert-warning">Ausgewaehltes Camp nicht gefunden.</p>';
		}
	}
}

if (!empty($_POST['tcamp_admin_preview_legacy'])) {
	$teamId = isset($_POST['team_id']) ? (int) $_POST['team_id'] : 0;
	$campId = isset($_POST['legacy_camp_id']) ? (int) $_POST['legacy_camp_id'] : 0;
	$days = isset($_POST['legacy_days']) ? (int) $_POST['legacy_days'] : (int) getConfig('trainingcamp_max_days', 5);
	if ($teamId > 0 && $campId > 0) {
		$campRes = $db->querySelect('p_staerke, p_technik, p_kondition, p_frische, p_zufriedenheit, name', 'trainingslager', 'id = %d', $campId, 1);
		$camp = $campRes->fetch_array();
		$campRes->free();
		if ($camp) {
			$durationScale = tcampDurationScaleAdmin($days);
			$factor = max(0, $days - 1) * $durationScale;
			$overS = (float) ($camp['p_staerke'] ?? 0) * $factor;
			$overT = (float) ($camp['p_technik'] ?? 0) * $factor;
			$overK = (float) ($camp['p_kondition'] ?? 0) * $factor;
			$overF = (float) ($camp['p_frische'] ?? 0) * $factor;
			$overZ = (float) ($camp['p_zufriedenheit'] ?? 0) * $factor;
			$res = $db->querySelect(
				"id, vorname, nachname, kunstname, marktwert, w_staerke, w_technik, w_kondition, w_frische, w_zufriedenheit",
				"spieler",
				"verein_id = %d AND status = '1' ORDER BY w_staerke DESC",
				$teamId,
				"0,20"
			);
			$rows = array();
			while ($p = $res->fetch_array()) {
				$name = trim((string) ($p['kunstname'] ?? ''));
				if (!strlen($name)) {
					$name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
				}
				$band = tcampStrengthBandByMvAdmin((int) ($p['marktwert'] ?? 0), (float) ($p['w_staerke'] ?? 0));
				$bandMin = (int) $band[0];
				$bandMax = (int) $band[1];
				$afterS = max($bandMin, min($bandMax, (float) ($p['w_staerke'] ?? 0) - $overS));
				$afterT = max(1, min(100, (float) ($p['w_technik'] ?? 0) - $overT));
				$afterK = max(1, min(100, (float) ($p['w_kondition'] ?? 0) - $overK));
				$rows[] = array(
					'name' => $name,
					'before_s' => (float) ($p['w_staerke'] ?? 0),
					'after_s' => $afterS,
					'before_t' => (float) ($p['w_technik'] ?? 0),
					'after_t' => $afterT,
					'before_k' => (float) ($p['w_kondition'] ?? 0),
					'after_k' => $afterK,
					'band' => $bandMin . '-' . $bandMax,
				);
			}
			$res->free();
			$legacyPreview = array(
				'camp_name' => (string) ($camp['name'] ?? ''),
				'days' => (int) $days,
				'rows' => $rows,
				'overS' => $overS,
				'overT' => $overT,
				'overK' => $overK,
				'overF' => $overF,
				'overZ' => $overZ,
			);
		}
	}
}

if (!empty($_POST['tcamp_admin_normalize']) && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}
if (!empty($_POST['tcamp_admin_normalize_legacy']) && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}

echo $flash;

// Team dropdown: show all clubs, not only clubs with history
$teamOptions = array();
$r = @$db->connection->query("SELECT V.id AS id, V.name AS name
	FROM verein V
	ORDER BY V.name ASC");
if ($r) {
	while ($row = $r->fetch_assoc()) {
		$teamOptions[] = $row;
	}
	$r->free();
}

echo '<form method="get" class="form-inline" style="margin: 8px 0 14px 0;">';
echo '<input type="hidden" name="site" value="trainingcamp-history-admin" />';
echo '<label style="margin-right:8px;"><strong>Verein</strong></label>';
echo '<select name="team_id" style="min-width:320px;margin-right:8px;">';
echo '<option value="0">--</option>';
foreach ($teamOptions as $opt) {
	$selected = ((int) $opt['id'] === $teamId) ? ' selected' : '';
	echo '<option value="' . (int) $opt['id'] . '"' . $selected . '>' . escapeOutput($opt['name']) . ' (#' . (int) $opt['id'] . ')</option>';
}
echo '</select>';
echo '<button class="btn btn-primary" type="submit">Anzeigen</button>';
echo '</form>';

if ($teamId > 0) {
	$hist = TrainingcampsDataService::getLastCompletedHistory($db, $teamId);
	if ($hist) {
		echo '<div class="well">';
		echo '<div><strong>Letztes Trainingslager</strong>: ' . escapeOutput((string) ($hist['camp_name'] ?? '')) . ' (' . escapeOutput((string) ($hist['camp_country'] ?? '')) . ')</div>';
		echo '<div><strong>Zeitraum</strong>: ' . escapeOutput($website->getFormattedDate((int) ($hist['datum_start'] ?? 0))) . ' - ' . escapeOutput($website->getFormattedDate((int) ($hist['datum_ende'] ?? 0))) . '</div>';
		echo '<div><strong>Abgeschlossen</strong>: ' . escapeOutput($website->getFormattedDate((int) ($hist['completed_at'] ?? 0))) . '</div>';
		echo '</div>';

		echo '<form method="post" onsubmit="return confirm(\'Normalisierung wirklich ausfuehren? (macht dein letztes Trainingslager wieder balanciert)\');">';
		echo '<input type="hidden" name="team_id" value="' . (int) $teamId . '" />';
		echo '<div class="form-actions">';
		echo '<button class="btn btn-warning" type="submit" name="tcamp_admin_normalize" value="1">Letztes Trainingslager normalisieren</button>';
		echo '</div>';
		echo '</form>';

		echo '<table class="table table-striped table-bordered" style="margin-top:10px;">';
		echo '<thead><tr><th>Spieler</th><th>Δ Stärke</th><th>Δ MW</th><th>Stärke</th><th>MW</th></tr></thead><tbody>';
		$rows = (array) ($hist['players'] ?? array());
		if (!count($rows)) {
			echo '<tr><td colspan="5" class="muted">Keine Spieler-Snapshots.</td></tr>';
		}
		foreach ($rows as $p) {
			$ds = (int) ($p['strength_after'] ?? 0) - (int) ($p['strength_before'] ?? 0);
			$dm = (int) ($p['marketvalue_after'] ?? 0) - (int) ($p['marketvalue_before'] ?? 0);
			echo '<tr>';
			echo '<td>' . escapeOutput((string) ($p['name'] ?? '')) . ' (#' . (int) ($p['player_id'] ?? 0) . ')</td>';
			echo '<td>' . ($ds >= 0 ? '+' : '') . number_format($ds, 0, ',', '.') . '</td>';
			echo '<td>' . ($dm >= 0 ? '+' : '-') . number_format(abs($dm), 0, ',', '.') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
			echo '<td>' . (int) ($p['strength_before'] ?? 0) . ' → ' . (int) ($p['strength_after'] ?? 0) . '</td>';
			echo '<td>' . number_format((int) ($p['marketvalue_before'] ?? 0), 0, ',', '.') . ' → ' . number_format((int) ($p['marketvalue_after'] ?? 0), 0, ',', '.') . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p class="alert alert-warning">Keine History gefunden.</p>';
		echo '<div class="well">';
		echo '<div><strong>Fallback fuer alte Trainingslager (vor History-Update)</strong></div>';
		echo '<p class="muted" style="margin:6px 0 10px 0;">Wenn dein Trainingslager vor dem Fix lag, kannst du hier Camp und Dauer manuell waehlen. Dann wird nur der ueberhoehte Pro-Tag-Anteil korrigiert.</p>';
		$camps = array();
		$cr = $db->querySelect('id, name', 'trainingslager', '1=1 ORDER BY name ASC');
		while ($c = $cr->fetch_array()) { $camps[] = $c; }
		$cr->free();
		$minDays = (int) getConfig('trainingcamp_min_days', 3);
		$maxDays = (int) getConfig('trainingcamp_max_days', 5);
		$selectedCampId = isset($_POST['legacy_camp_id']) ? (int) $_POST['legacy_camp_id'] : 0;
		$selectedDays = isset($_POST['legacy_days']) ? (int) $_POST['legacy_days'] : (int) $maxDays;

		// Auto-guess from latest booking entry in konto.
		$latestBooking = null;
		$frGuess = $db->querySelect('absender, datum, betrag', 'konto', 'verein_id = %d AND verwendung = \'trainingcamp_booking_costs_subject\' ORDER BY datum DESC', $teamId, 1);
		$latestBooking = $frGuess->fetch_array();
		$frGuess->free();
		if ($selectedCampId < 1 && $latestBooking) {
			$sender = trim((string) ($latestBooking['absender'] ?? ''));
			if ($sender !== '') {
				$campByName = $db->querySelect('id, preis_spieler_tag', 'trainingslager', 'name = \'%s\'', $sender, 1);
				$campNameRow = $campByName->fetch_array();
				$campByName->free();
				if ($campNameRow) {
					$selectedCampId = (int) ($campNameRow['id'] ?? 0);
					$costPerDay = (int) ($campNameRow['preis_spieler_tag'] ?? 0);
					$amountAbs = abs((int) ($latestBooking['betrag'] ?? 0));
					if ($costPerDay > 0) {
						$bestDays = $maxDays;
						$bestDelta = 1e9;
						for ($d = $minDays; $d <= $maxDays; $d++) {
							$playersFloat = $amountAbs / max(1, ($costPerDay * $d));
							$delta = abs($playersFloat - round($playersFloat));
							$playersRounded = (int) round($playersFloat);
							if ($playersRounded < 8 || $playersRounded > 80) {
								$delta += 0.5;
							}
							if ($delta < $bestDelta) {
								$bestDelta = $delta;
								$bestDays = $d;
							}
						}
						$selectedDays = $bestDays;
					}
				}
			}
		}

		echo '<form method="post" class="form-inline" onsubmit="return confirm(\'Legacy-Normalisierung ausfuehren?\');">';
		echo '<input type="hidden" name="team_id" value="' . (int) $teamId . '" />';
		echo '<label style="margin-right:6px;"><strong>Camp</strong></label>';
		echo '<select name="legacy_camp_id" style="min-width:260px;margin-right:10px;">';
		foreach ($camps as $c) {
			$cid = (int) ($c['id'] ?? 0);
			$sel = ($cid === $selectedCampId) ? ' selected' : '';
			echo '<option value="' . $cid . '"' . $sel . '>' . escapeOutput((string) ($c['name'] ?? '')) . '</option>';
		}
		echo '</select>';
		echo '<label style="margin-right:6px;"><strong>Tage</strong></label>';
		echo '<input type="number" name="legacy_days" value="' . (int) $selectedDays . '" min="' . (int) $minDays . '" max="' . (int) $maxDays . '" style="width:90px;margin-right:10px;" />';
		echo '<button class="btn btn-info" type="submit" name="tcamp_admin_preview_legacy" value="1">Neue Werte Vorschau</button> ';
		echo '<button class="btn btn-warning" type="submit" name="tcamp_admin_normalize_legacy" value="1">Legacy normalisieren</button>';
		echo '</form>';

		if (!empty($legacyPreview)) {
			echo '<div style="margin-top:10px;" class="alert alert-info">';
			echo '<strong>Vorschau:</strong> Camp ' . escapeOutput((string) $legacyPreview['camp_name']) . ', ' . (int) $legacyPreview['days'] . ' Tage. ';
			echo 'Abzug Extra-Effekt: Stärke ' . number_format((float) $legacyPreview['overS'], 2, ',', '.') . ', Technik ' . number_format((float) $legacyPreview['overT'], 2, ',', '.') . ', Kondition ' . number_format((float) $legacyPreview['overK'], 2, ',', '.') . '.';
			echo '</div>';
			echo '<table class="table table-condensed table-bordered">';
			echo '<thead><tr><th>Spieler</th><th>Band</th><th>Stärke</th><th>Technik</th><th>Kondition</th></tr></thead><tbody>';
			foreach ((array) ($legacyPreview['rows'] ?? array()) as $r) {
				echo '<tr>';
				echo '<td>' . escapeOutput((string) ($r['name'] ?? '')) . '</td>';
				echo '<td>' . escapeOutput((string) ($r['band'] ?? '')) . '</td>';
				echo '<td>' . number_format((float) ($r['before_s'] ?? 0), 1, ',', '.') . ' → ' . number_format((float) ($r['after_s'] ?? 0), 1, ',', '.') . '</td>';
				echo '<td>' . number_format((float) ($r['before_t'] ?? 0), 1, ',', '.') . ' → ' . number_format((float) ($r['after_t'] ?? 0), 1, ',', '.') . '</td>';
				echo '<td>' . number_format((float) ($r['before_k'] ?? 0), 1, ',', '.') . ' → ' . number_format((float) ($r['after_k'] ?? 0), 1, ',', '.') . '</td>';
				echo '</tr>';
			}
			if (!count((array) ($legacyPreview['rows'] ?? array()))) {
				echo '<tr><td colspan="5" class="muted">Keine Vorschau-Daten gefunden.</td></tr>';
			}
			echo '</tbody></table>';
		}

		// Optional reconstruction hints from finance logs.
		echo '<hr style="margin:14px 0;" />';
		echo '<div><strong>Gefundene Buchungen (Konto-Hinweis)</strong></div>';
		$fr = $db->querySelect(
			'absender, datum, betrag',
			'konto',
			'verein_id = %d AND verwendung = \'trainingcamp_booking_costs_subject\' ORDER BY datum DESC',
			$teamId,
			'0,10'
		);
		$hasRows = false;
		echo '<table class="table table-condensed table-bordered" style="margin-top:8px;"><thead><tr><th>Datum</th><th>Camp (Sender)</th><th>Betrag</th></tr></thead><tbody>';
		while ($row = $fr->fetch_array()) {
			$hasRows = true;
			echo '<tr>';
			echo '<td>' . escapeOutput($website->getFormattedDate((int) ($row['datum'] ?? 0))) . '</td>';
			echo '<td>' . escapeOutput((string) ($row['absender'] ?? '')) . '</td>';
			echo '<td>' . number_format(abs((int) ($row['betrag'] ?? 0)), 0, ',', '.') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
			echo '</tr>';
		}
		$fr->free();
		if (!$hasRows) {
			echo '<tr><td colspan="3" class="muted">Keine passenden Konto-Buchungen gefunden.</td></tr>';
		}
		echo '</tbody></table>';
		echo '</div>';
	}
}

?>

