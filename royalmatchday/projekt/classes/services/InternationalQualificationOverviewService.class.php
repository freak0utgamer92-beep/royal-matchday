<?php

class InternationalQualificationOverviewService {
	public static function rows(DbConnection $db) {
		$rows = array();
		$blocked = array();
		if (self::tableExists($db, 'federation_international_block')) {
			$q = @$db->connection->query("SELECT team_id,COUNT(*) AS block_count,MAX(created_at) AS blocked_at,"
				. "MAX(source_season_id) AS source_season_id,MAX(source_league_id) AS source_league_id"
				. " FROM federation_international_block WHERE consumed=0 GROUP BY team_id");
			if ($q) {
				while ($r = $q->fetch_assoc()) $blocked[(int) $r['team_id']] = $r;
				$q->free();
			}
		}
		if (self::tableExists($db, 'international_competition_qualification')) {
			$sql = "SELECT Q.season_id,Q.season_name,Q.competition,Q.rank_pos,Q.team_id,T.name AS team_name,L.name AS league_name,L.land"
				. " FROM international_competition_qualification Q"
				. " INNER JOIN verein T ON T.id=Q.team_id LEFT JOIN liga L ON L.id=Q.league_id"
				. " ORDER BY Q.season_id DESC,Q.competition ASC,Q.rank_pos ASC,T.name ASC";
			$q = @$db->connection->query($sql);
			if ($q) {
				while ($r = $q->fetch_assoc()) {
					$r['source'] = 'qualification';
					$block = $blocked[(int) $r['team_id']] ?? array();
					$r['blocked'] = $block ? 1 : 0;
					$r['block_count'] = (int) ($block['block_count'] ?? 0);
					$r['blocked_at'] = (string) ($block['blocked_at'] ?? '');
					$r['block_source_season_id'] = (int) ($block['source_season_id'] ?? 0);
					$r['block_source_league_id'] = (int) ($block['source_league_id'] ?? 0);
					$rows[] = $r;
				}
				$q->free();
			}
		}
		$names = array(
			strtolower(trim((string) getConfig('intcomp_cl_name', 'Champions League'))) => 'cl',
			strtolower(trim((string) getConfig('intcomp_el_name', 'Europa League'))) => 'el',
			strtolower(trim((string) getConfig('intcomp_ecl_name', 'Conference League'))) => 'ecl',
		);
		$sql = "SELECT M.saison_id,S.name AS season_name,M.pokalname,M.home_verein,M.gast_verein,TH.name AS home_name,TG.name AS guest_name"
			. " FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id"
			. " INNER JOIN verein TH ON TH.id=M.home_verein INNER JOIN verein TG ON TG.id=M.gast_verein"
			. " WHERE M.spieltyp='Pokalspiel' ORDER BY M.saison_id DESC,M.id DESC";
		$q = @$db->connection->query($sql);
		$currentSeen = array();
		if ($q) {
			while ($m = $q->fetch_assoc()) {
				$key = strtolower(trim((string) $m['pokalname']));
				if (!isset($names[$key])) continue;
				foreach (array(array('id'=>$m['home_verein'],'name'=>$m['home_name']),array('id'=>$m['gast_verein'],'name'=>$m['guest_name'])) as $team) {
					$seenKey = (int) $m['saison_id'] . '|' . $names[$key] . '|' . (int) $team['id'];
					if (isset($currentSeen[$seenKey])) continue;
					$currentSeen[$seenKey] = true;
					$rows[] = array('season_id'=>(int)$m['saison_id'],'season_name'=>(string)$m['season_name'],'competition'=>$names[$key],
						'rank_pos'=>0,'team_id'=>(int)$team['id'],'team_name'=>(string)$team['name'],'league_name'=>'','land'=>'',
						'source'=>'current','blocked'=>0);
				}
			}
			$q->free();
		}
		return $rows;
	}

	public static function revokeActiveBlocks(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !self::tableExists($db, 'federation_international_block')) return 0;
		$result = @$db->connection->query("UPDATE federation_international_block SET consumed=1"
			. " WHERE team_id=" . $teamId . " AND consumed=0");
		return $result ? max(0, (int) $db->connection->affected_rows) : 0;
	}

	private static function handleRevokeRequest(DbConnection $db) {
		if (!isset($_POST['revoke_international_block'])) return '';
		global $admin;
		if (!empty($admin['r_demo'])) {
			return '<div class="alert alert-error">Im Demo-Modus können internationale Sperren nicht geändert werden.</div>';
		}
		$teamId = (int) $_POST['revoke_international_block'];
		$affected = self::revokeActiveBlocks($db, $teamId);
		if ($affected > 0) {
			return '<div class="alert alert-success">Der internationale Ausschluss wurde aufgehoben. Der Verein ist für die gespeicherte Qualifikation wieder freigegeben.</div>';
		}
		return '<div class="alert alert-warning">Für diesen Verein wurde keine aktive internationale Sperre mehr gefunden.</div>';
	}

	public static function render(DbConnection $db, $compact = false) {
		$actionFeedback = self::handleRevokeRequest($db);
		$rows = self::rows($db);
		$latestSeason = 0;
		// Im Scheduler ist die gespeicherte Qualifikation für die Folgesaison
		// maßgeblich. Laufende Pokalzeilen dürfen diese Auswahl nicht verdrängen.
		foreach ($rows as $row) {
			if ((string) ($row['source'] ?? '') === 'qualification') {
				$latestSeason = max($latestSeason, (int) ($row['season_id'] ?? 0));
			}
		}
		if ($latestSeason < 1) foreach ($rows as $row) $latestSeason = max($latestSeason, (int) ($row['season_id'] ?? 0));
		if ($compact) echo '<h3>Internationale Qualifikation – Kontrolle vor Saisonstart</h3>';
		else echo '<h1>Internationale Teilnehmer &amp; Qualifikation</h1>';
		if ($actionFeedback !== '') echo $actionFeedback;
		if (class_exists('InternationalCompetitionService')) {
			$profile = InternationalCompetitionService::getQualificationProfile($db, $latestSeason);
			$counts = (array) ($profile['counts'] ?? array());
			echo '<div class="alert alert-success"><strong>Gespeicherte Startliste:</strong> '
				. '1–3 CL · 4–6 EL · 7–9 ECL'
				. ' · Teilnehmer: CL ' . (int) ($counts['cl'] ?? 0)
				. ' · EL ' . (int) ($counts['el'] ?? 0)
				. (((int) ($counts['ecl'] ?? 0)) > 0 ? ' · ECL ' . (int) $counts['ecl'] : '') . '</div>';
		}
		echo '<div class="alert alert-info">Die gespeicherten Teilnehmer werden aus dem Saisonwechsel übernommen. Aktive Sperren werden in der Liste angezeigt.</div>';
		if (!$rows) {
			echo '<div class="alert alert-warning">Noch keine gespeicherten internationalen Qualifikationen vorhanden.</div>';
			return;
		}
		echo '<table class="table table-striped table-bordered"><thead><tr><th>Saison</th><th>Wettbewerb</th><th>Verein</th><th>Herkunft</th><th>Rang</th><th>Status</th><th>Aktion</th></tr></thead><tbody>';
		foreach ($rows as $row) {
			if ($compact && (int) $row['season_id'] !== $latestSeason) continue;
			$ok = empty($row['blocked']);
			$isCurrent = (string) ($row['source'] ?? '') === 'current';
			echo '<tr><td>' . escapeOutput((string) ($row['season_name'] ?: ('#' . $row['season_id']))) . '</td>';
			echo '<td>' . escapeOutput(strtoupper((string) $row['competition'])) . '</td>';
			echo '<td>' . escapeOutput((string) $row['team_name']) . '</td>';
			echo '<td>' . escapeOutput(trim((string) $row['land'] . ' · ' . (string) $row['league_name'], ' ·')) . '</td>';
			echo '<td>' . ($isCurrent ? '–' : (int) $row['rank_pos']) . '</td>';
			$status = $isCurrent ? 'Aktuell dabei' : ($ok ? 'Registriert' : 'Aktiv ausgeschlossen');
			echo '<td><span class="label ' . (($ok || $isCurrent) ? 'label-success' : 'label-important') . '">' . $status . '</span>';
			if (!$ok && !$isCurrent) {
				$blockedAt = trim((string) ($row['blocked_at'] ?? ''));
				$blockCount = max(1, (int) ($row['block_count'] ?? 1));
				echo '<div class="muted" style="margin-top:5px;">' . $blockCount . ' aktive Sperre' . ($blockCount === 1 ? '' : 'n');
				if ($blockedAt !== '') echo ' · seit ' . escapeOutput(date('d.m.Y H:i', strtotime($blockedAt)));
				echo '</div>';
			}
			echo '</td><td>';
			if (!$ok && !$isCurrent) {
				echo '<form method="post" style="margin:0;" onsubmit="return confirm(\'Internationalen Ausschluss für diesen Verein wirklich aufheben?\');">'
					. '<input type="hidden" name="revoke_international_block" value="' . (int) $row['team_id'] . '">'
					. '<button type="submit" class="btn btn-small btn-warning">Ausschluss aufheben</button></form>';
			} else {
				echo '–';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = $db->connection->real_escape_string((string) $table);
		$q = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $q && $q->num_rows > 0;
		if ($q) $q->free();
		return $exists;
	}
}
