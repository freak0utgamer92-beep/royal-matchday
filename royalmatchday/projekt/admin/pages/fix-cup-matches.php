<?php
/**
 * REPAIR SCRIPT: Fix incorrect Cup Match Names and ensure proper Cup Rounds are displayed
 * 
 * This script allows admins to:
 * 1. Synchronize existing cup match names with national cup configuration
 * 2. Remove duplicate teams from cup matches
 * 3. Verify all cup rounds are properly configured
 */

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin["r_spiele"]) {
	throw new Exception(getMessage("error_access_denied"));
}

/** WebSoccer im Admin: <code>$website</code> (adminglobal/global.inc), im Frontend oft <code>$websoccer</code>. */
if (!function_exists('fix_cup_matches_websoccer')) {
	function fix_cup_matches_websoccer() {
		if (isset($GLOBALS['website']) && $GLOBALS['website']) {
			return $GLOBALS['website'];
		}
		if (isset($GLOBALS['websoccer']) && $GLOBALS['websoccer']) {
			return $GLOBALS['websoccer'];
		}
		if (class_exists('WebSoccer', false)) {
			try {
				return WebSoccer::getInstance();
			} catch (Throwable $e) {
				return null;
			}
		}
		return null;
	}
}

if (!function_exists('extractSeasonLabelFromCupName')) {
	function extractSeasonLabelFromCupName($cupName) {
		$cupName = trim((string) $cupName);
		$m = array();
		if ($cupName !== '' && preg_match('/(Saison\s+\d+)$/i', $cupName, $m)) {
			return trim((string) $m[1]);
		}
		return '';
	}
}

if (!function_exists('detectCupTargetTeams')) {
	function detectCupTargetTeams(array $rounds) {
		$norm = array();
		foreach ($rounds as $r) {
			$rn = mb_strtolower(trim((string) $r), 'UTF-8');
			if ($rn !== '') $norm[] = $rn;
		}
		$has = function($needle) use ($norm) {
			foreach ($norm as $r) {
				if ($r === mb_strtolower($needle, 'UTF-8')) return true;
			}
			return false;
		};
		if ($has('Qualifikation') && $has('Runde 1') && $has('Achtelfinale')) return 24;
		if ($has('Achtelfinale')) return 16;
		if ($has('Viertelfinale')) return 8;
		if ($has('Halbfinale')) return 4;
		if ($has('Finale')) return 2;
		// If only qualification exists yet, default to 24-team tree (quali -> runde1 -> KO),
		// matching the user's national-cup setup.
		if ($has('Qualifikation')) return 24;
		return 0;
	}
}

if (!function_exists('targetTeamsToRoundLabels')) {
	function targetTeamsToRoundLabels($targetTeams) {
		$targetTeams = (int) $targetTeams;
		if ($targetTeams >= 36) return array('Qualifikation', 'Runde 1', 'Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale');
		if ($targetTeams >= 24) return array('Qualifikation', 'Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale');
		if ($targetTeams >= 16) return array('Qualifikation', 'Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale');
		if ($targetTeams >= 8) return array('Qualifikation', 'Viertelfinale', 'Halbfinale', 'Finale');
		if ($targetTeams >= 4) return array('Halbfinale', 'Finale');
		return array('Finale');
	}
}

if (!function_exists('stripSeasonFromCupName')) {
	function stripSeasonFromCupName($cupName) {
		$cupName = trim((string) $cupName);
		$cupName = preg_replace('/\s+Saison\s+\d+\s*$/i', '', $cupName);
		return trim((string) $cupName);
	}
}

if (!function_exists('ligaHasCountryCodeColumn')) {
	function ligaHasCountryCodeColumn(DbConnection $db) {
		try {
			$r = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE 'country_code'");
			$ok = ($r && (int) $r->num_rows > 0);
			if ($r) $r->free();
			return $ok;
		} catch (\Throwable $e) {
			return false;
		}
	}
}

if (!function_exists('pairTeamsPreferDifferentCountry')) {
	/**
	 * @param array<int,array{team_id:int,country:string}> $teams
	 * @return array<int,array{home:int,guest:int}>
	 */
	function pairTeamsPreferDifferentCountry(array $teams) {
		$buckets = array();
		foreach ($teams as $t) {
			$cid = trim((string) ($t['country'] ?? ''));
			$tid = (int) ($t['team_id'] ?? 0);
			if ($tid < 1) continue;
			if ($cid === '') $cid = '__';
			if (!isset($buckets[$cid])) $buckets[$cid] = array();
			$buckets[$cid][] = $tid;
		}
		// sort buckets by size desc
		uksort($buckets, function($a, $b) use ($buckets) {
			$da = isset($buckets[$a]) ? count($buckets[$a]) : 0;
			$db = isset($buckets[$b]) ? count($buckets[$b]) : 0;
			if ($da === $db) return strcmp((string) $a, (string) $b);
			return ($da > $db) ? -1 : 1;
		});
		$pairs = array();
		while (true) {
			// pick two largest non-empty buckets
			$keys = array();
			foreach ($buckets as $k => $arr) {
				if (count($arr)) $keys[] = $k;
			}
			if (count($keys) < 2) break;
			$a = $keys[0];
			$b = $keys[1];
			$home = array_shift($buckets[$a]);
			$guest = array_shift($buckets[$b]);
			$pairs[] = array('home' => (int) $home, 'guest' => (int) $guest);
		}
		// leftover: pair within remaining bucket(s)
		$left = array();
		foreach ($buckets as $arr) {
			foreach ($arr as $tid) $left[] = (int) $tid;
		}
		for ($i = 0; $i + 1 < count($left); $i += 2) {
			$pairs[] = array('home' => (int) $left[$i], 'guest' => (int) $left[$i + 1]);
		}
		return $pairs;
	}
}

echo "<h1>Pokal-Daten Reparatur & Synchronisation</h1>";

$message = '';
$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : '';
$repairActions=array('sync_names','remove_duplicates','fill_missing','repair_ko_looser_paths',
 'purge_unplayed_rematches','quali_winners_reroute','pending_purge_quali_reroute');
if (in_array($action,$repairActions,true) && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne die Reparaturmaske und bestätige die gewünschte Aktion dort.',true);
 return;
}


// ===== ACTION 1: Synchronize Cup Names =====
if ($action === 'sync_names' && isset($_POST['confirm_sync'])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	
	$fixed = 0;
	$checked = 0;
	
	// Get all distinct cup names from matches
	$cupResult = $db->querySelect(
		'DISTINCT pokalname',
		'spiel',
		"spieltyp = 'Pokalspiel' AND COALESCE(pokalname, '') <> '' ORDER BY pokalname ASC"
	);
	
	while ($cupRow = $cupResult->fetch_array()) {
		$oldName = trim((string) ($cupRow['pokalname'] ?? ''));
		if ($oldName === '') continue;
		
		$checked++;
		
		// Get sample team from this cup to determine country
		$sampleMatch = $db->querySelect(
			'home_verein',
			'spiel',
			"spieltyp = 'Pokalspiel' AND pokalname = '%s'",
			$oldName,
			1
		);
		$sampleTeam = $sampleMatch->fetch_array();
		$sampleMatch->free();
		
		if (!$sampleTeam) continue;
		
		$teamId = (int) ($sampleTeam['home_verein'] ?? 0);
		if ($teamId < 1) continue;
		
		// Get team's league to determine country
		$leagueResult = $db->querySelect(
			'land',
			'verein INNER JOIN liga ON liga.id = verein.liga_id',
			'verein.id = %d',
			$teamId,
			1
		);
		$leagueRow = $leagueResult->fetch_array();
		$leagueResult->free();
		
		if (!$leagueRow) continue;
		
		$countryName = trim((string) ($leagueRow['land'] ?? ''));
		if ($countryName === '') continue;
		
		// Determine correct cup name using NationalCupService
		if (class_exists('NationalCupService')) {
			// Extract season from old name (e.g. "Some Cup Saison 1" -> "Saison 1")
			$seasonMatch = array();
			$seasonName = '';
			if (preg_match('/(Saison\s+\d+)$/i', $oldName, $seasonMatch)) {
				$seasonName = $seasonMatch[1];
			}
			
			// Try to resolve correct name
			try {
				$leagueId = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
				$leagueRow2 = $leagueId->fetch_array();
				$leagueId->free();
				if ($leagueRow2 && isset($leagueRow2['liga_id'])) {
					$newName = NationalCupService::getCupNameForLeagueSeason(
						$db,
						(int) $leagueRow2['liga_id'],
						$seasonName
					);
					
					if ($newName !== '' && $newName !== $oldName) {
						$db->queryUpdate(
							array('pokalname' => $newName),
							'spiel',
							"spieltyp = 'Pokalspiel' AND pokalname = '%s'",
							$oldName
						);
						$fixed++;
						$message .= "<div class='alert alert-info'>Synchronisiert: \"$oldName\" → \"$newName\"</div>";
					}
				}
			} catch (Exception $e) {
				// Silently skip if resolution fails
			}
		}
	}
	$cupResult->free();
	
	$message = "<div class='alert alert-success'><strong>Synchronisation abgeschlossen!</strong><br>Geprüft: $checked | Synchronisiert: $fixed</div>" . $message;
}

// ===== ACTION 2: Remove Duplicate Teams from Cups =====
if ($action === 'remove_duplicates' && isset($_POST['confirm_remove'])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	
	$removed = 0;
	
	// Step A: remove obvious invalid self-matches (home == guest)
	$selfResult = $db->querySelect(
		'id, pokalname, pokalrunde, home_verein, gast_verein',
		'spiel',
		"spieltyp = 'Pokalspiel' AND home_verein = gast_verein AND home_verein > 0"
	);
	while ($dupRow = $selfResult->fetch_array()) {
		$matchId = (int) ($dupRow['id'] ?? 0);
		$cupName = escapeOutput($dupRow['pokalname'] ?? '');
		$roundName = escapeOutput($dupRow['pokalrunde'] ?? '');
		$teamId = (int) ($dupRow['home_verein'] ?? 0);
		$db->queryDelete('spiel', 'id = %d', $matchId);
		$removed++;
		$message .= "<div class='alert alert-warning'>Gelöscht: Ungültiges Selbstspiel $matchId ($cupName - $roundName, Team ID $teamId)</div>";
	}
	$selfResult->free();

	// Step A2: remove reserve-team cup matches (II/III/U23 or explicit reserve flags)
	$reserveResult = $db->querySelect(
		'S.id, S.pokalname, S.pokalrunde, S.home_verein, S.gast_verein',
		'spiel AS S'
		. ' LEFT JOIN verein AS H ON H.id = S.home_verein'
		. ' LEFT JOIN verein AS G ON G.id = S.gast_verein'
		. ' LEFT JOIN liga AS HL ON HL.id = H.liga_id'
		. ' LEFT JOIN liga AS GL ON GL.id = G.liga_id',
		"S.spieltyp = 'Pokalspiel' AND ("
		. " (H.is_reserve IS NOT NULL AND H.is_reserve = 1)"
		. " OR (G.is_reserve IS NOT NULL AND G.is_reserve = 1)"
		. " OR (HL.is_reserve IS NOT NULL AND HL.is_reserve = 1)"
		. " OR (GL.is_reserve IS NOT NULL AND GL.is_reserve = 1)"
		. " OR H.name LIKE '%% II' OR H.name LIKE '%% III' OR H.name LIKE '%% U23'"
		. " OR G.name LIKE '%% II' OR G.name LIKE '%% III' OR G.name LIKE '%% U23'"
		. ")"
	);
	while ($resRow = $reserveResult->fetch_array()) {
		$matchId = (int) ($resRow['id'] ?? 0);
		$cupName = escapeOutput($resRow['pokalname'] ?? '');
		$roundName = escapeOutput($resRow['pokalrunde'] ?? '');
		$db->queryDelete('spiel', 'id = %d', $matchId);
		$removed++;
		$message .= "<div class='alert alert-warning'>Gelöscht: Reserve-Team Match $matchId ($cupName - $roundName)</div>";
	}
	$reserveResult->free();

	// Step B: Pokal — pro Pokal/Runde nur gültige offene Ansetzungen (Bucket **ohne** rohe saison_id:
	// sonst 17 vs. NULL/0 → getrennte Buckets → dieselbe Mannschaft doppelt, Mehrfach-Heim/Gast-Diagnose).
	// (1) „Zombie“: Team laut K.-o. bereits vor dieser Runde ausgeschieden (MatchesDataService).
	// (2) Mehrfach-Einsatz / doppeltes Paar: behält die höhere spiel.id (neuere Reparatur/Ansetzung), frühere Phantom-Zeilen weg.
	// Nur unberechnete Spiele — gewertete Historie wird nicht angetastet.
	$roundResult = $db->querySelect(
		'S.id, S.saison_id, S.pokalname, S.pokalrunde, S.datum, S.home_verein, S.gast_verein, H.name AS home_name, G.name AS guest_name',
		'spiel AS S LEFT JOIN verein AS H ON H.id = S.home_verein LEFT JOIN verein AS G ON G.id = S.gast_verein',
		"S.spieltyp = 'Pokalspiel' AND S.home_verein > 0 AND S.gast_verein > 0"
		. " AND (S.berechnet IS NULL OR S.berechnet = '' OR S.berechnet = '0')"
		. ' ORDER BY S.saison_id ASC, S.pokalname ASC, S.pokalrunde ASC, S.datum ASC, S.id ASC'
	);
	$buckets = array();
	while ($row = $roundResult->fetch_array()) {
		$matchId = (int) ($row['id'] ?? 0);
		$cupNameRaw = trim((string) ($row['pokalname'] ?? ''));
		$roundNameRaw = trim((string) ($row['pokalrunde'] ?? ''));
		$roundNameKey = ($roundNameRaw !== '') ? $roundNameRaw : '__EMPTY_ROUND__';
		$seasonLabel = extractSeasonLabelFromCupName($cupNameRaw);
		$cupKeyNorm = function_exists('mb_strtolower') ? mb_strtolower($cupNameRaw, 'UTF-8') : strtolower($cupNameRaw);
		$slotRound = $seasonLabel . '|' . $cupKeyNorm . '|' . $roundNameKey;
		if ($matchId < 1) {
			continue;
		}
		if (!isset($buckets[$slotRound])) {
			$buckets[$slotRound] = array();
		}
		$buckets[$slotRound][] = $row;
	}
	$roundResult->free();

	foreach ($buckets as $slotRound => $rows) {
		if (!count($rows)) {
			continue;
		}
		$head = $rows[0];
		$cupNameRaw = trim((string) ($head['pokalname'] ?? ''));
		$roundNameRaw = trim((string) ($head['pokalrunde'] ?? ''));
		$bucketSaison = 0;
		foreach ($rows as $r0) {
			$sid0 = (int) ($r0['saison_id'] ?? 0);
			if ($sid0 > 0) {
				$bucketSaison = max($bucketSaison, $sid0);
			}
		}
		if ($bucketSaison < 1 && $cupNameRaw !== '' && class_exists('MatchesDataService')) {
			$bucketSaison = MatchesDataService::resolveDominantPokalSeasonIdForCup($db, $cupNameRaw);
		}
		$elim = array();
		if ($bucketSaison > 0 && $cupNameRaw !== '' && $roundNameRaw !== '' && class_exists('MatchesDataService')) {
			$elim = MatchesDataService::pokalEliminatedTeamIdsBeforeRound($db, $cupNameRaw, $bucketSaison, $roundNameRaw);
		}
		$alive = array();
		foreach ($rows as $row) {
			$mid = (int) ($row['id'] ?? 0);
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($mid < 1 || $h < 1 || $g < 1) {
				continue;
			}
			if (count($elim) && (($h > 0 && !empty($elim[$h])) || ($g > 0 && !empty($elim[$g])))) {
				$db->queryDelete('spiel', 'id = %d', $mid);
				$removed++;
				$message .= "<div class='alert alert-warning'>Gelöscht: Pokal-Zombie (ausgeschiedenes Team) $mid (" . escapeOutput($cupNameRaw) . ' - ' . escapeOutput($roundNameRaw !== '' ? $roundNameRaw : '?') . ")</div>";
				continue;
			}
			$alive[] = $row;
		}
		usort($alive, function ($a, $b) {
			return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
		});
		$usedTeam = array();
		$pairIdSeen = array();
		$pairNameSeen = array();
		foreach ($alive as $row) {
			$matchId = (int) ($row['id'] ?? 0);
			$homeId = (int) ($row['home_verein'] ?? 0);
			$guestId = (int) ($row['gast_verein'] ?? 0);
			$homeName = strtolower(trim((string) ($row['home_name'] ?? '')));
			$guestName = strtolower(trim((string) ($row['guest_name'] ?? '')));
			$pairA = min($homeId, $guestId) . '-' . max($homeId, $guestId);
			$pairN = ($homeName !== '' && $guestName !== '')
				? ((strcmp($homeName, $guestName) <= 0) ? ($homeName . '||' . $guestName) : ($guestName . '||' . $homeName))
				: '';
			$dup = false;
			$dupReason = '';
			if (isset($pairIdSeen[$pairA])) {
				$dup = true;
				$dupReason = 'doppeltes Paar (IDs)';
			}
			if (!$dup && $pairN !== '' && isset($pairNameSeen[$pairN])) {
				$dup = true;
				$dupReason = 'doppeltes Paar (Namen)';
			}
			if (!$dup && $homeId > 0 && isset($usedTeam[$homeId])) {
				$dup = true;
				$dupReason = 'Verein mehrfach (ID ' . $homeId . ')';
			}
			if (!$dup && $guestId > 0 && isset($usedTeam[$guestId])) {
				$dup = true;
				$dupReason = 'Verein mehrfach (ID ' . $guestId . ')';
			}
			if (!$dup && $homeName !== '' && isset($usedTeam['n:' . $homeName])) {
				$dup = true;
				$dupReason = 'Verein mehrfach (Name)';
			}
			if (!$dup && $guestName !== '' && isset($usedTeam['n:' . $guestName])) {
				$dup = true;
				$dupReason = 'Verein mehrfach (Name)';
			}
			if ($dup) {
				$db->queryDelete('spiel', 'id = %d', $matchId);
				$removed++;
				$message .= "<div class='alert alert-warning'>Gelöscht: $dupReason Match $matchId (" . escapeOutput($cupNameRaw) . ' - ' . escapeOutput($roundNameRaw !== '' ? $roundNameRaw : 'Runde 1') . ')</div>';
				continue;
			}
			$pairIdSeen[$pairA] = true;
			if ($pairN !== '') {
				$pairNameSeen[$pairN] = true;
			}
			if ($homeId > 0) {
				$usedTeam[$homeId] = true;
			}
			if ($guestId > 0) {
				$usedTeam[$guestId] = true;
			}
			if ($homeName !== '') {
				$usedTeam['n:' . $homeName] = true;
			}
			if ($guestName !== '') {
				$usedTeam['n:' . $guestName] = true;
			}
		}
	}

	// Step B3: identical open league fixtures (same season, league, matchday, pairing) — keep lowest id.
	$leagueRes = $db->querySelect(
		'S.id, S.saison_id, S.liga_id, S.spieltag, S.home_verein, S.gast_verein',
		'spiel AS S',
		"S.spieltyp = 'Ligaspiel' AND S.home_verein > 0 AND S.gast_verein > 0"
		. " AND (S.berechnet IS NULL OR S.berechnet = '' OR S.berechnet = '0')"
		. ' ORDER BY S.saison_id ASC, S.liga_id ASC, S.spieltag ASC, S.datum ASC, S.id ASC'
	);
	$seenLeague = array();
	while ($lrow = $leagueRes->fetch_array()) {
		$mid = (int) ($lrow['id'] ?? 0);
		$lsid = (int) ($lrow['saison_id'] ?? 0);
		$llid = (int) ($lrow['liga_id'] ?? 0);
		$std = (int) ($lrow['spieltag'] ?? 0);
		$lh = (int) ($lrow['home_verein'] ?? 0);
		$lg = (int) ($lrow['gast_verein'] ?? 0);
		if ($mid < 1 || $lsid < 1 || $llid < 1) {
			continue;
		}
		$pairK = min($lh, $lg) . '-' . max($lh, $lg);
		$lk = $lsid . '|' . $llid . '|' . $std . '|' . $pairK;
		if (isset($seenLeague[$lk])) {
			$db->queryDelete('spiel', 'id = %d', $mid);
			$removed++;
			$message .= "<div class='alert alert-warning'>Gelöscht: doppeltes Ligaspiel $mid (Saison $lsid, Liga $llid, Spieltag $std, Paar $pairK)</div>";
			continue;
		}
		$seenLeague[$lk] = true;
	}
	$leagueRes->free();

	if ($removed > 0) {
		$message = "<div class='alert alert-success'><strong>Mehrfach-Vereine bereinigt!</strong><br>Gelöschte Matches: $removed</div>" . $message;
	} else {
		$message = "<div class='alert alert-info'>Keine mehrfachen Vereine / doppelten Ligaspiele in den geprüften Daten gefunden.</div>";
	}
}

// ===== ACTION 4: Auto fill all cup competitions =====
if ($action === 'fill_missing' && isset($_POST['confirm_fill'])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	$configuredTargetTeams = array();
	if (class_exists('NationalCupService')) {
		$preview = NationalCupService::getCompetitionPreview($db);
		foreach ((array) $preview as $prow) {
			$n = trim((string) ($prow['name'] ?? ''));
			$t = (int) ($prow['team_count'] ?? 0);
			if ($n !== '' && $t > 1) {
				$configuredTargetTeams[mb_strtolower($n, 'UTF-8')] = $t;
			}
		}
	}

	$cupRes = $db->querySelect(
		'DISTINCT pokalname',
		'spiel',
		"spieltyp = 'Pokalspiel' AND COALESCE(pokalname, '') <> '' ORDER BY pokalname ASC"
	);
	$cups = array();
	while ($row = $cupRes->fetch_array()) {
		$n = trim((string) ($row['pokalname'] ?? ''));
		if ($n !== '') $cups[] = $n;
	}
	$cupRes->free();
	$totalAddedMatches = 0;
	$totalTouchedCups = 0;
	$logs = '';

	foreach ($cups as $cupName) {
		$roundRes = $db->querySelect(
			'DISTINCT COALESCE(pokalrunde, \'\') AS pokalrunde, MIN(datum) AS first_date',
			'spiel',
			"spieltyp = 'Pokalspiel' AND pokalname = '%s' GROUP BY COALESCE(pokalrunde, '') ORDER BY first_date ASC",
			array($cupName)
		);
		$rounds = array();
		while ($r = $roundRes->fetch_array()) {
			$rn = trim((string) ($r['pokalrunde'] ?? ''));
			if ($rn === '') $rn = 'Qualifikation';
			$rounds[] = $rn;
		}
		$roundRes->free();
		if (!count($rounds)) {
			// No rounds in match table (shouldn't happen if cupName came from matches), skip.
			continue;
		}
		$firstRound = (string) $rounds[0];

		// Merge with configured cup_round structure so detection also works
		// when only first-round matches exist in `spiel`.
		$cupRoundNames = array();
		$cupLookup = $db->querySelect('id', 'cup', "name = '%s' AND archived != '1'", $cupName, 1);
		$cupRow = $cupLookup->fetch_array();
		$cupLookup->free();
		$cupId = (int) ($cupRow['id'] ?? 0);
		if ($cupId > 0) {
			$cr = $db->querySelect('name', 'cup_round', 'cup_id = %d ORDER BY firstround_date ASC, id ASC', $cupId);
			while ($rr = $cr->fetch_array()) {
				$rn = trim((string) ($rr['name'] ?? ''));
				if ($rn !== '') $cupRoundNames[] = $rn;
			}
			$cr->free();
		}
		$roundsForDetection = array_values(array_unique(array_merge($rounds, $cupRoundNames)));
		$targetTeams = detectCupTargetTeams($roundsForDetection);
		$cupBaseNameKey = mb_strtolower(stripSeasonFromCupName($cupName), 'UTF-8');
		if ($cupBaseNameKey !== '' && isset($configuredTargetTeams[$cupBaseNameKey])) {
			$targetTeams = max($targetTeams, (int) $configuredTargetTeams[$cupBaseNameKey]);
		}
		if ($targetTeams < 2) continue;

		$existing = $db->querySelect(
			'S.id, S.home_verein, S.gast_verein, S.saison_id, S.datum, HL.land AS home_land, GL.land AS guest_land',
			'spiel AS S LEFT JOIN verein AS HV ON HV.id = S.home_verein LEFT JOIN liga AS HL ON HL.id = HV.liga_id LEFT JOIN verein AS GV ON GV.id = S.gast_verein LEFT JOIN liga AS GL ON GL.id = GV.liga_id',
			"S.spieltyp = 'Pokalspiel' AND S.pokalname = '%s' AND (S.pokalrunde = '%s' OR (COALESCE(S.pokalrunde,'') = '' AND '%s' = 'Qualifikation')) ORDER BY S.datum ASC, S.id ASC",
			array($cupName, $firstRound, $firstRound)
		);
		$usedTeams = array();
		$seasonIdHint = 0;
		$countries = array();
		$dateHint = 0;
		while ($row = $existing->fetch_array()) {
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($h > 0) $usedTeams[$h] = true;
			if ($g > 0) $usedTeams[$g] = true;
			$sid = (int) ($row['saison_id'] ?? 0);
			if ($sid > 0) $seasonIdHint = $sid;
			$dt = (int) ($row['datum'] ?? 0);
			if ($dt > 0 && $dateHint < 1) $dateHint = $dt;
			$l1 = strtoupper(trim((string) ($row['home_land'] ?? '')));
			$l2 = strtoupper(trim((string) ($row['guest_land'] ?? '')));
			if ($l1 !== '') $countries[$l1] = true;
			if ($l2 !== '') $countries[$l2] = true;
		}
		$existing->free();

		// Ensure full round structure exists in cup_round so frontend shows all rounds
		// even when later rounds have no matches yet.
		if ($cupId < 1) {
			$cupLookup2 = $db->querySelect('id', 'cup', "name = '%s' AND archived != '1'", $cupName, 1);
			$cupRow2 = $cupLookup2->fetch_array();
			$cupLookup2->free();
			$cupId = (int) ($cupRow2['id'] ?? 0);
		}
		if ($cupId < 1) {
			$db->queryInsert(array('name' => $cupName, 'archived' => '0'), 'cup');
			$cupId = (int) $db->getLastInsertedId();
		}
		if ($cupId > 0) {
			$existingRounds = array();
			$er = $db->querySelect('name', 'cup_round', 'cup_id = %d', $cupId);
			while ($rowEr = $er->fetch_array()) {
				$rn = trim((string) ($rowEr['name'] ?? ''));
				if ($rn !== '') $existingRounds[$rn] = true;
			}
			$er->free();
			$needRoundLabels = targetTeamsToRoundLabels($targetTeams);
			$prevRoundId = 0;
			$dateCursor = ($dateHint > 0 ? $dateHint : time());
			$createdRounds = 0;
			foreach ($needRoundLabels as $label) {
				if (isset($existingRounds[$label])) {
					$ridRes = $db->querySelect('id', 'cup_round', "cup_id = %d AND name = '%s' ORDER BY id ASC", array($cupId, $label), 1);
					$ridRow = $ridRes->fetch_array();
					$ridRes->free();
					$prevRoundId = (int) ($ridRow['id'] ?? 0);
					continue;
				}
				$db->queryInsert(array(
					'cup_id' => (string) $cupId,
					'name' => (string) $label,
					'firstround_date' => (string) $dateCursor,
					'secondround_date' => '',
					'groupmatches' => '0',
					'finalround' => ($label === 'Finale' ? '1' : '0'),
					'from_winners_round_id' => ($prevRoundId > 0 ? (string) $prevRoundId : ''),
					'from_loosers_round_id' => ''
				), 'cup_round');
				$prevRoundId = (int) $db->getLastInsertedId();
				$dateCursor += 14 * 24 * 3600;
				$createdRounds++;
			}
			if ($createdRounds > 0) {
				$logs .= "<div class='alert alert-info'>Rundenstruktur ergänzt: " . escapeOutput($cupName) . " - hinzugefügt: $createdRounds Runden.</div>";
			}
		}

		$currentTeams = count($usedTeams);
		// Note: Even if no fill is needed, we still keep the "structure sync" above.
		if ($currentTeams >= $targetTeams) {
			continue;
		}
		$needTeams = $targetTeams - $currentTeams;
		if ($needTeams % 2 !== 0) $needTeams++;

		$where = "V.status = '1'"
			. " AND (V.nationalteam IS NULL OR V.nationalteam = '0')"
			. " AND (V.is_reserve IS NULL OR V.is_reserve = 0)"
			. " AND (L.is_reserve IS NULL OR L.is_reserve = 0)"
			. " AND V.name NOT LIKE '%% II'"
			. " AND V.name NOT LIKE '%% III'"
			. " AND V.name NOT LIKE '%% U23'";
		if (count($countries)) {
			$escCountries = array();
			foreach (array_keys($countries) as $c) {
				$escCountries[] = "'" . $db->connection->real_escape_string($c) . "'";
			}
			$where .= " AND UPPER(COALESCE(L.land,'')) IN (" . implode(',', $escCountries) . ")";
		}
		$where .= " ORDER BY V.id ASC";
		$hasCc = ligaHasCountryCodeColumn($db);
		$cols = $hasCc ? "V.id AS team_id, COALESCE(L.country_code,'') AS cc, COALESCE(L.land,'') AS land" : "V.id AS team_id, COALESCE(L.land,'') AS land";
		$candRes = $db->querySelect($cols, 'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id', $where, array());
		$candidates = array();
		while ($row = $candRes->fetch_array()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid < 1 || isset($usedTeams[$tid])) continue;
			$country = '';
			if ($hasCc) {
				$country = strtoupper(trim((string) ($row['cc'] ?? '')));
			}
			if ($country === '') {
				$country = strtoupper(trim((string) ($row['land'] ?? '')));
			}
			$candidates[] = array('team_id' => $tid, 'country' => $country);
		}
		$candRes->free();
		if (count($candidates) < $needTeams) {
			$logs .= "<div class='alert alert-warning'>Übersprungen: " . escapeOutput($cupName) . " (" . escapeOutput($firstRound) . ") - benötigt $needTeams Teams, verfügbar nur " . count($candidates) . ".</div>";
			continue;
		}
		$selected = array_slice($candidates, 0, $needTeams);
		$pairs = pairTeamsPreferDifferentCountry($selected);
		$added = 0;
		foreach ($pairs as $p) {
			$insert = array(
				'spieltyp' => 'Pokalspiel',
				'pokalname' => $cupName,
				'pokalrunde' => $firstRound,
				'home_verein' => (int) ($p['home'] ?? 0),
				'gast_verein' => (int) ($p['guest'] ?? 0),
				'datum' => ($dateHint > 0 ? $dateHint : time())
			);
			if ((int) $insert['home_verein'] < 1 || (int) $insert['gast_verein'] < 1) {
				continue;
			}
			if ($seasonIdHint > 0) {
				$insert['saison_id'] = $seasonIdHint;
			}
			$db->queryInsert($insert, 'spiel');
			$added++;
		}
		if ($added > 0) {
			$totalTouchedCups++;
			$totalAddedMatches += $added;
			$logs .= "<div class='alert alert-info'>Aufgefüllt: " . escapeOutput($cupName) . " (" . escapeOutput($firstRound) . ") - hinzugefügt: $added Spiele, Ziel-Teams: $targetTeams. Rundenstruktur synchronisiert.</div>";
		}
	}

	if ($totalAddedMatches > 0) {
		$message = "<div class='alert alert-success'><strong>Automatisches Auffüllen abgeschlossen!</strong><br>Bearbeitete Pokale: $totalTouchedCups | Neue Spiele: $totalAddedMatches</div>" . $logs;
	} else {
		$message = "<div class='alert alert-info'>Kein Pokal musste automatisch aufgefüllt werden.</div>" . $logs;
	}
}

// ===== ACTION 3: Verify Cup Rounds Configuration =====
if ($action === 'verify_rounds') {
	$issues = array();
	
	// Get all cup names from matches
	$cupResult = $db->querySelect(
		'DISTINCT pokalname, COUNT(*) as match_count',
		'spiel',
		"spieltyp = 'Pokalspiel' AND COALESCE(pokalname, '') <> '' GROUP BY pokalname ORDER BY pokalname ASC"
	);
	
	$cupList = array();
	while ($cupRow = $cupResult->fetch_array()) {
		$cupName = trim((string) ($cupRow['pokalname'] ?? ''));
		$matchCount = (int) ($cupRow['match_count'] ?? 0);
		if ($cupName !== '') {
			$cupList[] = array('name' => $cupName, 'matches' => $matchCount);
		}
	}
	$cupResult->free();
	
	if (empty($cupList)) {
		$message = "<div class='alert alert-info'>Keine Pokalspiele in der Datenbank gefunden.</div>";
	} else {
		$message = "<div class='alert alert-info'><strong>Gefundene Pokale:</strong>";
		foreach ($cupList as $cup) {
			$message .= "<br>• " . escapeOutput($cup['name']) . " (" . $cup['matches'] . " Spiele)";
		}
		$message .= "</div>";
		
		// Now check if these are showing in getCupRoundsByCupname
		if (class_exists('MatchesDataService')) {
			$displayedCups = MatchesDataService::getCupRoundsByCupname(fix_cup_matches_websoccer(), $db);
			$message .= "<div class='alert alert-info'><strong>Angezeigte Pokale (Frontend):</strong>";
			if (empty($displayedCups)) {
				$message .= "<br><em class='text-danger'>⚠️ KEINE POKALE WERDEN ANGEZEIGT!</em>";
			} else {
				foreach ($displayedCups as $cupName => $rounds) {
					$message .= "<br>• " . escapeOutput($cupName) . " (" . count($rounds) . " Runden)";
					foreach ($rounds as $round) {
						$message .= "<br>&nbsp;&nbsp;→ " . escapeOutput($round);
					}
				}
			}
			$message .= "</div>";
		}
	}
	$koRes = @$db->connection->query(
		'SELECT COUNT(*) AS c FROM cup_round'
		. ' WHERE from_winners_round_id > 0 AND from_loosers_round_id > 0'
		. ' AND from_winners_round_id = from_loosers_round_id'
	);
	if ($koRes && ($kr = $koRes->fetch_array())) {
		$badKo = (int) ($kr['c'] ?? 0);
		if ($badKo > 0) {
			$message .= "<div class='alert alert-danger'><strong>⚠️ K.-o.-Konfigurationsfehler:</strong> "
				. $badKo . " <code>cup_round</code>-Zeile(n) mit <code>from_loosers_round_id = from_winners_round_id</code> "
				. "(Sieger und Verlierer derselben Vorrunde landen in einer Warteschlange). "
				. "Bitte unten <strong>Punkt 5 — K.-o.-Bracket reparieren</strong> ausführen.</div>";
		}
		$koRes->free();
	} elseif ($koRes) {
		$koRes->free();
	}
}

// ===== ACTION 5: Repair KO bracket — Verlierer-Pfad darf nicht derselbe Vorrunden-Eintrag wie Sieger-Pfad sein =====
if ($action === 'repair_ko_looser_paths' && isset($_POST['confirm_repair_ko'])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$badSql = 'SELECT R.id AS round_id, R.name AS round_name, C.name AS cup_name'
		. ' FROM cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id'
		. ' WHERE R.from_winners_round_id > 0 AND R.from_loosers_round_id > 0'
		. ' AND R.from_winners_round_id = R.from_loosers_round_id';
	$badRes = @$db->connection->query($badSql);
	$badRows = array();
	if ($badRes) {
		while ($br = $badRes->fetch_array(MYSQLI_ASSOC)) {
			$badRows[] = $br;
		}
		$badRes->free();
	}
	$roundIds = array();
	foreach ($badRows as $br) {
		$rid = (int) ($br['round_id'] ?? 0);
		if ($rid > 0) {
			$roundIds[$rid] = true;
		}
	}
	$fixedRounds = 0;
	if (count($roundIds)) {
		$upd = @$db->connection->query(
			'UPDATE cup_round SET from_loosers_round_id = NULL'
			. ' WHERE from_winners_round_id > 0 AND from_loosers_round_id > 0'
			. ' AND from_winners_round_id = from_loosers_round_id'
		);
		if ($upd !== false) {
			$fixedRounds = (int) $db->connection->affected_rows;
		}
	}
	$clearedPending = 0;
	if (count($roundIds)) {
		$idList = implode(',', array_map('intval', array_keys($roundIds)));
		if ($idList !== '') {
			$delP = @$db->connection->query('DELETE FROM cup_round_pending WHERE cup_round_id IN (' . $idList . ')');
			if ($delP !== false) {
				$clearedPending = (int) $db->connection->affected_rows;
			}
		}
	}
	$deletedMatches = 0;
	if (!empty($_POST['delete_unplayed_bad_rounds']) && count($badRows)) {
		foreach ($badRows as $br) {
			$cn = $db->connection->real_escape_string(trim((string) ($br['cup_name'] ?? '')));
			$rn = $db->connection->real_escape_string(trim((string) ($br['round_name'] ?? '')));
			if ($cn === '' || $rn === '') {
				continue;
			}
			$delM = @$db->connection->query(
				"DELETE FROM spiel WHERE spieltyp = 'Pokalspiel' AND pokalname = '{$cn}' AND pokalrunde = '{$rn}'"
				. " AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0')"
			);
			if ($delM !== false) {
				$deletedMatches += (int) $db->connection->affected_rows;
			}
		}
	}
	$detail = '';
	foreach ($badRows as $br) {
		$detail .= '<br>• ' . escapeOutput((string) ($br['cup_name'] ?? '')) . ' → Runde «' . escapeOutput((string) ($br['round_name'] ?? '')) . '» (cup_round.id=' . (int) ($br['round_id'] ?? 0) . ')';
	}
	if ($detail === '') {
		$detail = '<br><em>Keine fehlerhaften Einträge (from_loosers = from_winners) gefunden.</em>';
	}
	$message = '<div class="alert alert-success"><strong>K.-o.-Pfade geprüft/repariert</strong><br>'
		. 'Geänderte cup_round-Zeilen: ' . (int) $fixedRounds
		. ' | cup_round_pending gelöscht: ' . (int) $clearedPending
		. ' | Unberechnete Spiele der betroffenen Runden gelöscht: ' . (int) $deletedMatches
		. '</div>'
		. '<div class="alert alert-info"><strong>Betroffene Runden (vor der Reparatur):</strong>' . $detail . '</div>'
		. '<div class="alert alert-warning">Neue Auslosung: Nach dem Löschen unberechneter Spiele müssen die nächsten Runden '
		. 'erneut entstehen — entweder durch erneutes Abspielen der letzten Qualifikationsspiele (Simulator) '
		. 'oder durch manuelles Anlegen der Paarungen. Der Code verhindert künftig Sieger+Verlierer in derselben Pending-Schlange.</div>';
}

// ===== ACTION 6: Diagnose — gleiche Paarung Qualifikation vs. spätere K.-o.-Runde, cup_round-Pfade, Pending =====
if ($action === 'diagnose_cup_bracket') {
	$parts = array();

	$sqlRem = 'SELECT s1.id AS qual_id, s2.id AS later_id, s1.pokalname,'
		. ' TRIM(s1.pokalrunde) AS qual_runde, TRIM(s2.pokalrunde) AS later_runde,'
		. ' s1.home_verein AS q_h, s1.gast_verein AS q_g, s2.home_verein AS n_h, s2.gast_verein AS n_g,'
		. ' s1.home_tore AS q_ht, s1.gast_tore AS q_gt, s2.berechnet AS later_berechnet, s1.saison_id AS s1_sid, s2.saison_id AS s2_sid'
		. ' FROM spiel s1'
		. ' INNER JOIN spiel s2 ON s1.pokalname = s2.pokalname'
		. ' AND s1.saison_id > 0 AND (s1.saison_id = s2.saison_id OR s2.saison_id IS NULL OR s2.saison_id = \'\' OR s2.saison_id = 0 OR s2.saison_id = \'0\')'
		. " AND s1.spieltyp = 'Pokalspiel' AND s2.spieltyp = 'Pokalspiel'"
		. " AND TRIM(s1.pokalrunde) = 'Qualifikation'"
		. " AND TRIM(s2.pokalrunde) <> 'Qualifikation'"
		. " AND s1.berechnet = '1'"
		. ' AND LEAST(s1.home_verein, s1.gast_verein) = LEAST(s2.home_verein, s2.gast_verein)'
		. ' AND GREATEST(s1.home_verein, s1.gast_verein) = GREATEST(s2.home_verein, s2.gast_verein)';
	$rem = @$db->connection->query($sqlRem);
	$parts[] = '<h4>Verdacht: identische Paarung Qualifikation → spätere Runde</h4><p class="muted">Bei reinem K.-o. sollte dieselbe Zweierkonstellation nicht erneut als Auslosung erscheinen. '
		. 'Join berücksichtigt fehlende <code>saison_id</code> in Folgerunden (ältere Engine ohne Saison in <code>spiel</code>).</p><table class="table table-bordered table-condensed"><thead><tr>'
		. '<th>pokalname</th><th>später</th><th>Quali-ID</th><th>Später-ID</th><th>Teams</th><th>Quali-Tore</th><th>berechnet später</th><th>saison_id qual/spät</th></tr></thead><tbody>';
	$remCount = 0;
	if ($rem) {
		while ($row = $rem->fetch_array(MYSQLI_ASSOC)) {
			$remCount++;
			$parts[] = '<tr><td>' . escapeOutput((string) ($row['pokalname'] ?? '')) . '</td>'
				. '<td>' . escapeOutput((string) ($row['later_runde'] ?? '')) . '</td>'
				. '<td>' . (int) ($row['qual_id'] ?? 0) . '</td>'
				. '<td>' . (int) ($row['later_id'] ?? 0) . '</td>'
				. '<td>' . (int) ($row['q_h'] ?? 0) . ' vs ' . (int) ($row['q_g'] ?? 0) . '</td>'
				. '<td>' . (int) ($row['q_ht'] ?? 0) . ':' . (int) ($row['q_gt'] ?? 0) . '</td>'
				. '<td>' . escapeOutput((string) ($row['later_berechnet'] ?? '')) . '</td>'
				. '<td>' . (int) ($row['s1_sid'] ?? 0) . ' / ' . escapeOutput((string) ($row['s2_sid'] ?? '')) . '</td></tr>';
		}
		$rem->free();
	}
	if ($remCount === 0) {
		$parts[] = '<tr><td colspan="8"><em>Keine Treffer.</em></td></tr>';
	}
	$parts[] = '</tbody></table>';

	$sqlBad = 'SELECT s2.id AS spiel_id, s2.pokalname, TRIM(s2.pokalrunde) AS runde, s2.home_verein, s2.gast_verein, s2.saison_id AS s2_sid'
		. " FROM spiel s2 WHERE s2.spieltyp = 'Pokalspiel'"
		. " AND (s2.berechnet IS NULL OR s2.berechnet = '' OR s2.berechnet = '0')"
		. ' AND EXISTS ('
		. ' SELECT 1 FROM spiel sl WHERE sl.spieltyp = \'Pokalspiel\' AND sl.berechnet = \'1\''
		. ' AND TRIM(sl.pokalname) = TRIM(s2.pokalname) AND sl.id <> s2.id AND sl.home_tore <> sl.gast_tore'
		. ' AND (sl.saison_id = s2.saison_id OR s2.saison_id IS NULL OR s2.saison_id = \'\' OR s2.saison_id = 0 OR s2.saison_id = \'0\')'
		. ' AND ('
		. ' (sl.home_verein = s2.home_verein AND sl.home_tore < sl.gast_tore) OR'
		. ' (sl.gast_verein = s2.home_verein AND sl.gast_tore < sl.home_tore) OR'
		. ' (sl.home_verein = s2.gast_verein AND sl.home_tore < sl.gast_tore) OR'
		. ' (sl.gast_verein = s2.gast_verein AND sl.gast_tore < sl.home_tore)'
		. ')) ORDER BY s2.pokalname ASC, s2.id ASC LIMIT 100';
	$bad = @$db->connection->query($sqlBad);
	$parts[] = '<h4>Verdacht: unberechnetes Spiel, obwohl ein Team bereits verloren hat (K.-o.)</h4>'
		. '<p class="muted">Z. B. PSV im Viertelfinale nach klarem Quali-Aus — oft wegen fehlender <code>saison_id</code> in der Folgerunde. '
		. '<strong>Punkt 9</strong> räumt das jetzt pro Pokal auf.</p>'
		. '<table class="table table-bordered table-condensed"><thead><tr>'
		. '<th>spiel.id</th><th>pokalname</th><th>Runde</th><th>home</th><th>guest</th><th>saison_id</th></tr></thead><tbody>';
	$badCount = 0;
	if ($bad) {
		while ($row = $bad->fetch_array(MYSQLI_ASSOC)) {
			$badCount++;
			$parts[] = '<tr><td>' . (int) ($row['spiel_id'] ?? 0) . '</td>'
				. '<td>' . escapeOutput((string) ($row['pokalname'] ?? '')) . '</td>'
				. '<td>' . escapeOutput((string) ($row['runde'] ?? '')) . '</td>'
				. '<td>' . (int) ($row['home_verein'] ?? 0) . '</td>'
				. '<td>' . (int) ($row['gast_verein'] ?? 0) . '</td>'
				. '<td>' . escapeOutput((string) ($row['s2_sid'] ?? '')) . '</td></tr>';
		}
		$bad->free();
	}
	if ($badCount === 0) {
		$parts[] = '<tr><td colspan="6"><em>Keine Treffer (max. 100 angezeigt).</em></td></tr>';
	}
	$parts[] = '</tbody></table>';

	$sqlPaths = 'SELECT R.id, C.name AS cup_name, R.name AS round_name, R.from_winners_round_id, R.from_loosers_round_id'
		. ' FROM cup_round R INNER JOIN cup C ON C.id = R.cup_id'
		. ' WHERE (R.from_loosers_round_id IS NOT NULL AND R.from_loosers_round_id <> 0)'
		. ' OR (R.from_winners_round_id IS NOT NULL AND R.from_winners_round_id <> 0)'
		. ' ORDER BY C.name ASC, R.id ASC';
	$pr = @$db->connection->query($sqlPaths);
	$parts[] = '<h4>cup_round: Sieger-/Verlierer-Pfade (alle mit Verknüpfung)</h4><table class="table table-bordered table-condensed"><thead><tr>'
		. '<th>cup</th><th>Runde</th><th>round.id</th><th>from_winners</th><th>from_loosers</th><th>gleich?</th></tr></thead><tbody>';
	$pathRows = 0;
	if ($pr) {
		while ($row = $pr->fetch_array(MYSQLI_ASSOC)) {
			$pathRows++;
			$fw = (int) ($row['from_winners_round_id'] ?? 0);
			$fl = (int) ($row['from_loosers_round_id'] ?? 0);
			$same = ($fw > 0 && $fl > 0 && $fw === $fl) ? '<strong class="text-danger">JA</strong>' : 'nein';
			$parts[] = '<tr><td>' . escapeOutput((string) ($row['cup_name'] ?? '')) . '</td>'
				. '<td>' . escapeOutput((string) ($row['round_name'] ?? '')) . '</td>'
				. '<td>' . (int) ($row['id'] ?? 0) . '</td>'
				. '<td>' . $fw . '</td><td>' . $fl . '</td><td>' . $same . '</td></tr>';
		}
		$pr->free();
	}
	if ($pathRows === 0) {
		$parts[] = '<tr><td colspan="6"><em>Keine cup_round-Verknüpfungen.</em></td></tr>';
	}
	$parts[] = '</tbody></table>';

	$sqlPen = 'SELECT C.name AS cup_name, R.name AS round_name, R.id AS round_id, COUNT(*) AS pending_n'
		. ' FROM cup_round_pending P'
		. ' INNER JOIN cup_round R ON R.id = P.cup_round_id'
		. ' INNER JOIN cup C ON C.id = R.cup_id'
		. ' GROUP BY C.name, R.name, R.id'
		. ' HAVING pending_n > 0'
		. ' ORDER BY C.name ASC, R.id ASC';
	$pe = @$db->connection->query($sqlPen);
	$parts[] = '<h4>cup_round_pending (Warteschlangen mit Einträgen)</h4><table class="table table-bordered table-condensed"><thead><tr>'
		. '<th>cup</th><th>Runde</th><th>round.id</th><th>Teams in Warteschlange</th></tr></thead><tbody>';
	$penRows = 0;
	if ($pe) {
		while ($row = $pe->fetch_array(MYSQLI_ASSOC)) {
			$penRows++;
			$parts[] = '<tr><td>' . escapeOutput((string) ($row['cup_name'] ?? '')) . '</td>'
				. '<td>' . escapeOutput((string) ($row['round_name'] ?? '')) . '</td>'
				. '<td>' . (int) ($row['round_id'] ?? 0) . '</td>'
				. '<td>' . (int) ($row['pending_n'] ?? 0) . '</td></tr>';
		}
		$pe->free();
	}
	if ($penRows === 0) {
		$parts[] = '<tr><td colspan="4"><em>Keine Pending-Einträge.</em></td></tr>';
	}
	$parts[] = '</tbody></table>';

	$message = '<div class="alert alert-info"><strong>Pokal-Diagnose</strong> (nur lesen, keine Änderungen)</div>' . implode('', $parts)
		. '<div class="alert alert-warning">Wenn Punkt 5 nichts findet: zweite Tabelle („bereits verloren“) und Rematch-Tabelle nutzen — oft fehlt <code>saison_id</code> in Folgerunden. '
		. '<strong>Punkt 9</strong> pro betroffenem Pokal ausführen; optional danach <strong>Punkt 7</strong> für klassische Quali-Rematches.</div>';
}

// ===== ACTION 7: Unberechnete „Rematch“-Spiele löschen (Quali-Paar erneut in späterer Runde) =====
if ($action === 'purge_unplayed_rematches' && isset($_POST['confirm_purge_rematches'])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$sqlIds = 'SELECT s2.id AS later_id'
		. ' FROM spiel s1'
		. ' INNER JOIN spiel s2 ON s1.pokalname = s2.pokalname'
		. ' AND s1.saison_id > 0 AND (s1.saison_id = s2.saison_id OR s2.saison_id IS NULL OR s2.saison_id = \'\' OR s2.saison_id = 0 OR s2.saison_id = \'0\')'
		. " AND s1.spieltyp = 'Pokalspiel' AND s2.spieltyp = 'Pokalspiel'"
		. " AND TRIM(s1.pokalrunde) = 'Qualifikation'"
		. " AND TRIM(s2.pokalrunde) <> 'Qualifikation'"
		. " AND s1.berechnet = '1'"
		. ' AND LEAST(s1.home_verein, s1.gast_verein) = LEAST(s2.home_verein, s2.gast_verein)'
		. ' AND GREATEST(s1.home_verein, s1.gast_verein) = GREATEST(s2.home_verein, s2.gast_verein)'
		. " AND (s2.berechnet IS NULL OR s2.berechnet = '' OR s2.berechnet = '0')";
	$res = @$db->connection->query($sqlIds);
	$ids = array();
	if ($res) {
		while ($row = $res->fetch_array(MYSQLI_ASSOC)) {
			$lid = (int) ($row['later_id'] ?? 0);
			if ($lid > 0) {
				$ids[$lid] = true;
			}
		}
		$res->free();
	}
	$deleted = 0;
	foreach (array_keys($ids) as $lid) {
		$db->queryDelete('spiel', 'id = %d', $lid);
		$deleted++;
	}
	$message = '<div class="alert alert-success"><strong>Gelöscht:</strong> ' . (int) $deleted
		. ' unberechnete Pokalspiele, bei denen dieselbe Zweierkonstellation wie in der Qualifikation erneut vorkam.</div>'
		. '<div class="alert alert-warning">Hinweis: Treffer erscheinen jetzt auch, wenn die Folgerunde <strong>ohne saison_id</strong> angelegt war. '
		. 'Leere ggf. noch <code>cup_round_pending</code> für betroffene Runden (Diagnose) und '
		. 'lösen Sie die nächste Runde durch <strong>Punkt 9</strong> oder Simulation neu aus.</div>';
}

// ===== ACTION 8: K.-o.-Sieger aller Runden nachziehen (ohne Ergebnisänderung, ohne Prämien-Doppelung) =====
if ($action === 'quali_winners_reroute' && isset($_POST['confirm_quali_reroute'])) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$ws = fix_cup_matches_websoccer();
	if (!$ws) {
		throw new Exception('WebSoccer-Kontext fehlt — bitte Seite neu laden. Wenn das weiterhin auftritt, prüfen Sie admin/config/global.inc.php ($website).');
	}
	require_once dirname(__FILE__) . '/../../classes/SimulationCupMatchHelper.class.php';
	$cupName = '';
	$saisonId = 0;
	$payload = isset($_POST['reroute_cup_payload']) ? trim((string) $_POST['reroute_cup_payload']) : '';
	if ($payload !== '') {
		$decoded = @json_decode((string) base64_decode($payload, true), true);
		if (is_array($decoded)) {
			$cupName = isset($decoded['c']) ? trim((string) $decoded['c']) : '';
			$saisonId = isset($decoded['s']) ? (int) $decoded['s'] : 0;
		}
	}
	if ($cupName === '' || $saisonId < 1) {
		$cupName = trim((string) ($_POST['reroute_cup_name'] ?? ''));
		$saisonId = (int) ($_POST['reroute_saison_id'] ?? 0);
	}
	if ($cupName === '' || $saisonId < 1) {
		$message = '<div class="alert alert-danger">Bitte einen Pokal (mit Saison) aus der Liste wählen — oder Pokalname und Saison-ID manuell angeben.</div>';
	} else {
		$agg = SimulationCupMatchHelper::rerouteAllCupKnockoutWinnersIfMissing($ws, $db, $saisonId, $cupName);
		$routed = (int) ($agg['routed'] ?? 0);
		$already = (int) ($agg['already'] ?? 0);
		$skipped = (int) ($agg['skipped'] ?? 0);
		$paired = (int) ($agg['paired_pending'] ?? 0);
		$byesR = (int) ($agg['byes_reseeded'] ?? 0);
		$rescQ = (int) ($agg['rescued_quali_pending'] ?? 0);
		$message = '<div class="alert alert-success"><strong>K.-o.-Sieger nachziehen (alle Runden)</strong><br>'
			. 'Neu geroutet: ' . $routed . ' | bereits korrekt (Sieger schon in Folgerunde): ' . $already
			. ' | übersprungen (Unentschieden/Finale/kein Setup/…): ' . $skipped
			. ' | <strong>Pending-Paarungen neu erzeugt:</strong> ' . $paired
			. ' | <strong>Freilos in Pending nachgetragen:</strong> ' . $byesR
			. ' | <strong>Fehlende K.-o.-Sieger in Pending (alle Runden):</strong> ' . $rescQ . '</div>'
			. '<div class="alert alert-info">Zuerst werden fehlende <strong>Freilos</strong> (laut Saison-/Stärke-Logik, über <code>cup_id</code> + Liga der gewählten Saison) und fehlende <strong>K.-o.-Sieger je Rundenübergang</strong> (Qualifikation→Hauptrunde, „Runde 1“→„Achtelfinale“, …) in <code>cup_round_pending</code> nachgetragen, dann alle Runden geroutet und Pending paarweise zu <code>spiel</code> verbunden. '
			. 'Gewertete Spiele bleiben unverändert; keine Prämien/Erfolge beim Nachziehen.</div>';
	}
}

// ===== ACTION 9: Pending bereinigen + alle Runden-Sieger erneut einreihen (gebrochene K.-o.) =====
if ($action === 'pending_purge_quali_reroute' && isset($_POST['confirm_pending_purge_reroute'])) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$ws = fix_cup_matches_websoccer();
	if (!$ws) {
		throw new Exception('WebSoccer-Kontext fehlt — bitte Seite neu laden. Wenn das weiterhin auftritt, prüfen Sie admin/config/global.inc.php ($website).');
	}
	require_once dirname(__FILE__) . '/../../classes/SimulationCupMatchHelper.class.php';
	$cupName = '';
	$saisonId = 0;
	$payload = isset($_POST['reroute2_cup_payload']) ? trim((string) $_POST['reroute2_cup_payload']) : '';
	if ($payload !== '') {
		$decoded = @json_decode((string) base64_decode($payload, true), true);
		if (is_array($decoded)) {
			$cupName = isset($decoded['c']) ? trim((string) $decoded['c']) : '';
			$saisonId = isset($decoded['s']) ? (int) $decoded['s'] : 0;
		}
	}
	if ($cupName === '' || $saisonId < 1) {
		$cupName = trim((string) ($_POST['reroute2_cup_name'] ?? ''));
		$saisonId = (int) ($_POST['reroute2_saison_id'] ?? 0);
	}
	if ($cupName === '' || $saisonId < 1) {
		$message = '<div class="alert alert-danger">Bitte einen Pokal (mit Saison) aus der Liste wählen — oder Pokalname und Saison-ID manuell angeben.</div>';
	} else {
		$backfilled = SimulationCupMatchHelper::backfillNullPokalSaisonForCup($db, $cupName, $saisonId);
		$deletedBad = SimulationCupMatchHelper::deleteUnplayedPokalWhereTeamAlreadyEliminated($db, $saisonId, $cupName);
		$purged = SimulationCupMatchHelper::purgeDefeatedFromCupPendingAllRounds($db, $saisonId, $cupName);
		$agg = SimulationCupMatchHelper::rerouteAllCupKnockoutWinnersIfMissing($ws, $db, $saisonId, $cupName);
		$routed = (int) ($agg['routed'] ?? 0);
		$already = (int) ($agg['already'] ?? 0);
		$skipped = (int) ($agg['skipped'] ?? 0);
		$paired = (int) ($agg['paired_pending'] ?? 0);
		$byesR = (int) ($agg['byes_reseeded'] ?? 0);
		$rescQ = (int) ($agg['rescued_quali_pending'] ?? 0);
		$detail = '';
		$message = '<div class="alert alert-success"><strong>Reparatur: Saison nachgezogen, Tote aus Ansetzungen, Pending, alle Runden</strong><br>'
			. '<code>saison_id</code> nachgetragen (leer/0): ' . (int) $backfilled
			. ' | Unberechnete Spiele mit bereits ausgeschiedenem Team gelöscht: ' . (int) $deletedBad
			. ' | Aus <code>cup_round_pending</code> entfernt (pro Runde nur „vorher eliminiert“): ' . (int) $purged
			. '<br>Neu geroutet: ' . $routed . ' | bereits korrekt: ' . $already
			. ' | übersprungen: ' . $skipped
			. ' | <strong>Pending-Paarungen neu erzeugt:</strong> ' . $paired
			. ' | <strong>Freilos in Pending nachgetragen:</strong> ' . $byesR
			. ' | <strong>Fehlende K.-o.-Sieger in Pending (alle Runden):</strong> ' . $rescQ . '</div>'
			. '<div class="alert alert-info">Quali mit <strong>Unentschieden</strong> bleibt übersprungen (z. B. 0:0) — dort Ergebnis/Verlängerung klären, dann erneut Punkt 9. '
			. 'Optional danach noch <strong>Punkt 7</strong> (Rematches Quali↔Folgerunde), falls die Diagnose solche Zeilen zeigt.</div>'
			. $detail;
	}
}

echo $message;

$qualiRerouteCupOptions = array();
if (isset($db) && isset($db->connection)) {
	$sqlOpts = "SELECT TRIM(s.pokalname) AS pn, s.saison_id AS sid FROM spiel s"
		. " INNER JOIN saison sa ON sa.id = s.saison_id AND sa.beendet = '0'"
		. " WHERE s.spieltyp = 'Pokalspiel'"
		. " AND TRIM(COALESCE(s.pokalrunde,'')) = 'Qualifikation' GROUP BY TRIM(s.pokalname), s.saison_id ORDER BY pn ASC, sid DESC";
	$rq = @$db->connection->query($sqlOpts);
	if ($rq) {
		while ($rw = $rq->fetch_array(MYSQLI_ASSOC)) {
			$pn = trim((string) ($rw['pn'] ?? ''));
			$sid = (int) ($rw['sid'] ?? 0);
			if ($pn === '' || $sid < 1) {
				continue;
			}
			$qualiRerouteCupOptions[] = array(
				'label' => $pn . ' · Saison-ID ' . $sid,
				'payload' => base64_encode(json_encode(array('c' => $pn, 's' => $sid), JSON_UNESCAPED_UNICODE)),
			);
		}
		$rq->free();
	}
}

?>

<div style="margin-top: 20px;">

<h3>1. Cup-Namen mit Konfiguration synchronisieren</h3>
<p>Wenn Ihre Pokale falsche Namen haben (z.B. "Nationaler Pokal Arge" statt "Copa Libertadores"), 
können Sie diese hier mit Ihrer Konfiguration synchronisieren.</p>

<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="sync_names">
	<input type="hidden" name="confirm_sync" value="1">
	<button type="submit" class="btn btn-warning">Pokalnamen synchronisieren</button>
</form>

<hr style="margin: 20px 0;">

<h3>2. Gleiche Vereine mehrfach pro Pokalrunde entfernen</h3>
<p>Entfernt nur <strong>unberechnete</strong> Pokalspiele: (a) <strong>Zombies</strong> — ein Team steht in der Runde noch offen, war aber nach K.-o.-Logik in einer <strong>früheren</strong> Runde dieses Pokals bereits ausgeschieden; (b) <strong>Duplikate</strong> — dieselbe Mannschaft oder dasselbe Paar mehrfach in derselben <code>saison_id</code>+Pokal+Runde: es bleibt die <strong>höhere spiel.id</strong> (typisch die neuere Reparatur), niedrigere Phantom-Zeilen werden gelöscht. Zusätzlich: doppelte offene Ligaspiele (gleiche Saison, Liga, Spieltag, Paar) — niedrigere id behalten.</p>

<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="remove_duplicates">
	<input type="hidden" name="confirm_remove" value="1">
	<button type="submit" class="btn btn-danger">Mehrfach-Vereine entfernen</button>
</form>

<hr style="margin: 20px 0;">

<h3>3. Pokalrunden-Konfiguration überprüfen</h3>
<p>Überprüft, welche Pokale in der Datenbank existieren und ob sie im Frontend angezeigt werden.</p>

<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="verify_rounds">
	<button type="submit" class="btn btn-info">Überprüfen</button>
</form>

<hr style="margin: 20px 0;">

<h3>4. Alle Pokalwettbewerbe automatisch prüfen und fehlende Teams auffüllen</h3>
<p>Das System erkennt Pokalstruktur und füllt pro Wettbewerb die erste Runde automatisch auf (ohne komplette Neugenerierung).</p>

<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="fill_missing">
	<input type="hidden" name="confirm_fill" value="1">
	<button type="submit" class="btn btn-primary">Alle Pokale automatisch auffüllen</button>
</form>

<hr style="margin: 20px 0;">

<h3>5. K.-o.-Bracket reparieren (falsche Zweitrunden-Paarungen)</h3>
<p>Wenn in <code>cup_round</code> für eine Runde <strong>dieselbe</strong> Vorrunde sowohl als
<code>from_winners_round_id</code> als auch als <code>from_loosers_round_id</code> eingetragen ist,
landen Sieger <em>und</em> Verlierer in derselben Warteschlange — typisch: im Viertelfinale wieder dieselben Teams wie in der Quali.</p>
<p>Diese Aktion setzt den Verlierer-Pfad zurück, leert <code>cup_round_pending</code> für betroffene Runden und kann
<strong>unberechnete</strong> Pokalspiele genau dieser (fehlerhaft verknüpften) Runden löschen, damit neu ausgelost werden kann.</p>

<form method="post" style="max-width:720px;">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="repair_ko_looser_paths">
	<input type="hidden" name="confirm_repair_ko" value="1">
	<label class="checkbox" style="display:block;margin:8px 0;">
		<input type="checkbox" name="delete_unplayed_bad_rounds" value="1" checked>
		Unberechnete Spiele (<code>berechnet</code> leer/0) der betroffenen Runden löschen (empfohlen, sonst bleiben falsche Paarungen in <code>spiel</code> stehen)
	</label>
	<button type="submit" class="btn btn-danger">K.-o.-Pfade &amp; Pending reparieren</button>
</form>

<hr style="margin: 20px 0;">

<h3>6. Pokal-Diagnose (lesen)</h3>
<p>Zeigt u. a.: dieselbe Paarung wie in der <strong>Qualifikation</strong> erneut in einer späteren Runde (Join mit fehlender <code>saison_id</code> in Folgerunden), <strong>ungespielte Ansetzungen mit bereits ausgeschiedenem Team</strong>, alle <code>cup_round</code>-Pfade und <code>cup_round_pending</code>.
Nutzen, wenn Punkt 5 „0 Treffer“ meldet, das Spielfeld aber trotzdem falsch wirkt.</p>
<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="diagnose_cup_bracket">
	<button type="submit" class="btn btn-default">Diagnose ausführen</button>
</form>

<hr style="margin: 20px 0;">

<h3>7. Unberechnete „Rematch“-Spiele löschen</h3>
<p>Löscht nur <code>spiel</code>-Zeilen, die <strong>noch nicht berechnet</strong> sind und bei denen <strong>dieselben zwei Vereins-IDs</strong> wie in einem bereits gewerteten Qualifikationsspiel desselben Pokals/Saison vorkommen.
Danach Pending prüfen/leeren und nächste Runde neu auslösen (siehe Diagnose).</p>
<form method="post" class="form-inline">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="purge_unplayed_rematches">
	<input type="hidden" name="confirm_purge_rematches" value="1">
	<button type="submit" class="btn btn-danger">Unberechnete Rematches löschen</button>
</form>

<div class="alert alert-success" style="max-width:860px;">
	<strong><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_title')); ?></strong>
	<p class="mb-0 small"><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_body')); ?></p>
</div>

<hr style="margin: 20px 0;">

<h3>8. K.-o.-Sieger nachziehen (alle Runden)</h3>
<p>Wenn gewertete Spiele in <strong>Qualifikation, Runde 1, Achtelfinale …</strong> existieren, die Sieger aber nicht in der jeweils nächsten Runde (Pending oder <code>spiel</code>) gelandet sind: fehlende Weiterleitung idempotent nachziehen — in der Reihenfolge der <code>cup_round</code>-Einträge.
<strong>Keine Änderung</strong> an Toren/Ergebnissen; <strong>keine doppelten Prämien</strong> (nur Routing wie nach regulärem Pokalende).</p>
<form method="post" style="max-width:640px;">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="quali_winners_reroute">
	<input type="hidden" name="confirm_quali_reroute" value="1">
	<label>Pokal + Saison (aus Datenbank, Saison-ID automatisch)</label>
	<?php if (count($qualiRerouteCupOptions)) { ?>
	<select name="reroute_cup_payload" class="input-block-level" style="width:100%;max-width:560px;" required>
		<?php foreach ($qualiRerouteCupOptions as $opt) { ?>
		<option value="<?php echo escapeOutput((string) $opt['payload']); ?>"><?php echo escapeOutput((string) $opt['label']); ?></option>
		<?php } ?>
	</select>
	<?php } else { ?>
	<p class="text-warning">Keine Qualifikationsspiele in <code>spiel</code> gefunden — Auswahl leer. Tragen Sie Werte manuell ein:</p>
	<input type="text" name="reroute_cup_name" class="input-block-level" style="width:100%;max-width:560px;" placeholder="Pokalname exakt wie in spiel.pokalname">
	<label style="margin-top:10px;">Saison-ID</label>
	<input type="number" name="reroute_saison_id" class="input-small" min="1" placeholder="1">
	<?php } ?>
	<p class="help-block" style="margin-top:8px;">Liste = alle Kombinationen aus <code>pokalname</code> + <code>saison_id</code>, für die mindestens ein Spiel mit Runde „Qualifikation“ existiert.
	<strong><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_short')); ?></strong></p>
	<p style="margin-top:12px;"><button type="submit" class="btn btn-primary">K.-o.-Sieger nachziehen</button></p>
</form>

<hr style="margin: 20px 0;">

<h3>9. Saison nachziehen + Tote aus Ansetzungen + Pending + alle Runden neu einreihen</h3>
<p><strong>Komplett-Reparatur pro Pokal</strong> (KNVB, Supertaça, …): (1) fehlende <code>saison_id</code> in Folgerunden-Spielen setzen — sonst schlagen Diagnose/Punkt 7 und alte Logik fehl; (2) <strong>unberechnete</strong> Spiele löschen, in denen ein Team im selben Pokal/Saison <strong>bereits verloren</strong> hat (z. B. PSV nach Quali-Niederlage im Viertelfinale); (3) geschlagene Teams aus <code>cup_round_pending</code> (nur pro Runde „vor dieser Runde ausgeschieden“); (4) fehlendes Routing für <strong>alle gewerteten K.-o.-Runden</strong> (Qualifikation bis …) nachziehen. Ohne Ergebnisänderung an gewerteten Spielen; keine Prämien-Doppelung beim Routing.</p>
<p class="muted">Quali mit <strong>Unentschieden</strong> (z. B. 0:0) wird übersprungen — dort zuerst korrigieren. Danach optional <strong>Punkt 7</strong> für klassische Quali-Rematches.</p>
<form method="post" style="max-width:640px;">
<?=acActionField($acCsrf)?>
	<input type="hidden" name="action" value="pending_purge_quali_reroute">
	<input type="hidden" name="confirm_pending_purge_reroute" value="1">
	<label>Pokal + Saison</label>
	<?php if (count($qualiRerouteCupOptions)) { ?>
	<select name="reroute2_cup_payload" class="input-block-level" style="width:100%;max-width:560px;" required>
		<?php foreach ($qualiRerouteCupOptions as $opt) { ?>
		<option value="<?php echo escapeOutput((string) $opt['payload']); ?>"><?php echo escapeOutput((string) $opt['label']); ?></option>
		<?php } ?>
	</select>
	<?php } else { ?>
	<p class="text-warning">Keine Qualifikation in <code>spiel</code> — manuell:</p>
	<input type="text" name="reroute2_cup_name" class="input-block-level" style="width:100%;max-width:560px;" placeholder="Pokalname exakt wie in spiel.pokalname">
	<label style="margin-top:10px;">Saison-ID</label>
	<input type="number" name="reroute2_saison_id" class="input-small" min="1" placeholder="1">
	<?php } ?>
	<p class="help-block" style="margin-top:8px;">Gilt für Pokale mit Runde „Qualifikation“. Für reine Zwischenrunden (z. B. Türkiye ohne betroffene Quali) zunächst Diagnose (Punkt 6) und ggf. manuelle Paarung.
	<strong><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_short')); ?></strong></p>
	<p style="margin-top:12px;"><button type="submit" class="btn btn-warning">Punkt 9 — Komplett-Reparatur</button></p>
</form>

</div>

<hr style="margin: 20px 0;">

<h3>ℹ️ Wichtige Hinweise:</h3>
<ol>
	<li><strong><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_title')); ?>:</strong>
		<p class="small"><?php echo escapeOutput(getMessage('fix_cup_matches_active_cup_seasons_body')); ?></p>
	</li>
	<li><strong>Copa Libertadores Namen-Problem:</strong>
		<p>Wenn Ihre Pokale "Nationaler Pokal Arge Saison 1" heißen statt "Copa Libertadores Saison 1", 
		überprüfen Sie bitte die Konfiguration unter <strong>"National Cup Konfiguration"</strong>:</p>
		<p>Gehen Sie zu: <strong>Admin → National Cup Konfiguration</strong> und überprüfen Sie:</p>
		<ul>
			<li><strong>Pokalnamen pro Land:</strong> Müssen den Ländern aus Ihren Ligen entsprechen (z.B. <code>Arge:Copa Libertadores;Bras:Copa Libertadores</code>)</li>
			<li><strong>Länderübergreifende Pokale:</strong> Müssen die exakten Ländernamen enthalten (z.B. <code>Copa Libertadores|Arge,Bras</code> oder <code>Copa Libertadores|BR,AR</code>)</li>
		</ul>
	</li>
	<li><strong>Pokale werden nicht angezeigt:</strong>
		<p>Nach dem Update sollten alle Pokale mit Spielen korrekt angezeigt werden. 
		Verwenden Sie "Überprüfen" um zu sehen, welche Pokale erkannt werden.</p>
	</li>
	<li><strong>Punkt 5 meldet „0 geändert“:</strong>
		<p>Dann ist <code>from_loosers_round_id = from_winners_round_id</code> in der DB nicht gesetzt.
		Trotzdem können falsche Paarungen aus <code>cup_round_pending</code>, doppelten Cup-Einträgen oder manuell angelegten Spielen stammen.
		Nutzen Sie <strong>Punkt 6 — Diagnose</strong> und ggf. <strong>Punkt 7</strong> (nur unberechnete Rematches).</p>
	</li>
	<li><strong>Feyenoord–PSV, Ajax „Gegner offen“, fehlender Sieger:</strong>
		<p>Oft hatten Folgerunden-Spiele <strong>keine saison_id</strong> — dann finden Punkt 6/7 keine Rematch-Zeilen. <strong>Punkt 9</strong> setzt die Saison, entfernt Tote aus unberechneten Ansetzungen, bereinigt Pending (eng nach Runde) und zieht fehlende Sieger-Weiterleitungen für <strong>alle</strong> gewerteten Runden nach. Quali-Remis (0:0) zuerst klären.</p>
	</li>
	<li><strong>Gleiche Teams mehrfach:</strong>
		<p>Dies wird ab jetzt durch Validierung verhindert. Bestehende Doppel-Matches können Sie mit 
		"Doppel-Teams entfernen" löschen.</p>
	</li>
</ol>

?>
