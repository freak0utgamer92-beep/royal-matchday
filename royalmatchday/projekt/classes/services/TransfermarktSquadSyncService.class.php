<?php
require_once dirname(__FILE__) . '/TransfermarktImportService.class.php';
require_once dirname(__FILE__) . '/ImportGovernanceService.class.php';

/**
 * Preview/apply workflow for real-life Transfermarkt squad corrections.
 *
 * This deliberately bypasses WebSoccer's transfer domain: no fee, finance
 * booking, transfer history, news, AI reaction or manager statistic is written.
 */
class TransfermarktSquadSyncService {
	const SOURCE = 'transfermarkt';
	const ENTITY = 'roster_sync';

	public static function isInstalled(DbConnection $db) {
		return ImportGovernanceService::tableExists($db, ImportGovernanceService::QUEUE_TABLE)
			&& ImportGovernanceService::tableExists($db, ImportGovernanceService::QUEUE_ITEM_TABLE)
			&& ImportGovernanceService::tableExists($db, ImportGovernanceService::MAPPING_TABLE)
			&& self::hasColumn($db, 'spieler', 'transfermarkt_player_id');
	}

	public static function getTrackedClubs(DbConnection $db) {
		$out = array();
		$sql = "SELECT V.id,V.name,V.transfermarkt_verein_id,L.land,L.name AS league_name "
			. "FROM verein V LEFT JOIN liga L ON L.id=V.liga_id "
			. "WHERE V.transfermarkt_verein_id IS NOT NULL AND V.transfermarkt_verein_id<>'' "
			. "AND (V.parent_club_id IS NULL OR V.parent_club_id=0) "
			. "AND (V.team_type IS NULL OR V.team_type='' OR V.team_type='first') "
			. "ORDER BY L.land,V.name";
		$res = $db->connection->query($sql);
		while ($res && ($row = $res->fetch_assoc())) $out[] = $row;
		if ($res) $res->free();
		return $out;
	}

	public static function getResolutionTargets(DbConnection $db) {
		$out = array();
		$sql = "SELECT V.id,V.name,V.team_type,V.is_reserve,V.parent_club_id,V.transfermarkt_verein_id,L.land,L.name AS league_name "
			. "FROM verein V LEFT JOIN liga L ON L.id=V.liga_id "
			. "WHERE V.status='1' AND (V.nationalteam IS NULL OR V.nationalteam='0') ORDER BY L.land,V.name,V.team_type";
		$res = $db->connection->query($sql);
		while ($res && ($row = $res->fetch_assoc())) $out[] = $row;
		if ($res) $res->free();
		return $out;
	}

	public static function buildPreview(DbConnection $db, array $clubIds, $seasonId, $adminId, $includeLoanData = false) {
		if (!self::isInstalled($db)) throw new Exception('Bitte zuerst Migration 202608130004 ausführen.');
		@set_time_limit(0);
		@ini_set('max_execution_time', '0');
		@ignore_user_abort(true);
		$seasonId = preg_match('/^\d{4}$/', (string) $seasonId) ? (string) $seasonId : date('Y');
		$tracked = self::getTrackedClubs($db);
		$allTrackedClubs = $tracked;
		$wanted = array_values(array_filter(array_map('intval', $clubIds)));
		$warnings = array();
		$backfilledIds = self::backfillMissingExternalIds($db, $tracked, $seasonId, $wanted, $warnings);
		$tracked = self::getTrackedClubs($db);
		if (count($wanted)) {
			$tracked = array_values(array_filter($tracked, function($club) use ($wanted) {
				return in_array((int) $club['id'], $wanted, true);
			}));
		}
		if (!count($tracked)) throw new Exception('Keine Transfermarkt-Vereine für den Abgleich ausgewählt.');

		$now = time();
		$db->queryInsert(array(
			'source' => self::SOURCE, 'entity_type' => self::ENTITY,
			'label' => 'Kader-Abgleich ' . date('d.m.Y H:i', $now), 'status' => 'scanning',
			'total_items' => '0', 'new_count' => '0', 'changed_count' => '0',
			'unmapped_count' => '0', 'conflict_count' => '0', 'applied_count' => '0',
			'payload_json' => json_encode(array('season_id' => $seasonId, 'clubs' => array_column($tracked, 'id'), 'snapshot_created_at' => $now), JSON_UNESCAPED_UNICODE),
			'created_by' => (string) max(0, (int) $adminId), 'created_at' => (string) $now, 'updated_at' => (string) $now,
		), ImportGovernanceService::QUEUE_TABLE);
		$queueId = (int) $db->getLastInsertedId();
		$allInternal = self::loadInternalPlayers($db);
		$byExternal = array();
		$byIdentity = array();
		$clubsByTmName = array();
		foreach ($allTrackedClubs as $knownClub) {
			$key = self::clubLookupKey((string) ($knownClub['name'] ?? ''));
			if ($key !== '') $clubsByTmName[$key][] = $knownClub;
		}
		foreach ($allInternal as $player) {
			$tmId = (int) ($player['transfermarkt_player_id'] ?? 0);
			if ($tmId > 0) $byExternal[(string) $tmId][] = $player;
			$key = self::identityKey((string) $player['vorname'] . ' ' . (string) $player['nachname'], (string) ($player['geburtstag'] ?? ''));
			$byIdentity[$key][] = $player;
		}

		$seenExternal = array();
		$stats = array('total' => 0, 'new' => 0, 'changed' => 0, 'loans' => 0, 'unmapped' => 0, 'conflict' => 0, 'unchanged' => 0, 'clubs_checked' => 0, 'ids_backfilled' => $backfilledIds, 'club_errors' => $warnings, 'loan_diagnostics' => array(), 'loan_scan_counts' => array());
		foreach ($tracked as $club) {
			try {
				$squad = TransfermarktImportService::fetchCurrentSquadForClub((int) $club['transfermarkt_verein_id'], $seasonId);
				$stats['clubs_checked']++;
			} catch (Throwable $e) {
				$stats['club_errors'][] = (string) $club['name'] . ': ' . $e->getMessage();
				continue;
			}
			// TM's individual club page is stable and contains only this club's arrivals.
			// One request per selected club is much faster than player-profile crawling and
			// does not depend on the brittle competition-wide page layout.
			$clubLoans = array();
			if ($includeLoanData) {
				try {
					foreach (TransfermarktImportService::fetchClubLoanArrivals((int) $club['transfermarkt_verein_id'], $seasonId) as $loan) {
						$clubLoans[(int) $loan['tm_player_id']] = $loan;
					}
				} catch (Throwable $loanError) {
					$stats['club_errors'][] = (string) $club['name'] . ': TM-Leihdaten konnten nicht geladen werden: ' . $loanError->getMessage();
				}
				$stats['loan_scan_counts'][] = array('club' => (string) $club['name'], 'tm_club_id' => (int) $club['transfermarkt_verein_id'], 'rows' => count($clubLoans));
			}
			foreach ($squad as $tmPlayer) {
				$tmId = (int) ($tmPlayer['tm_player_id'] ?? 0);
				if ($tmId < 1) continue;
				$seenExternal[(string) $tmId] = true;
				$candidates = isset($byExternal[(string) $tmId]) ? $byExternal[(string) $tmId] : array();
				$confidence = count($candidates) === 1 ? 100 : 0;
				if (!count($candidates)) {
					$key = self::identityKey((string) ($tmPlayer['full_name'] ?? ''), (string) ($tmPlayer['birthday'] ?? ''));
					$candidates = isset($byIdentity[$key]) ? $byIdentity[$key] : array();
					$confidence = count($candidates) === 1 ? 90 : 0;
				}
				$status = 'new';
				$internalId = 0;
				$oldClubId = 0;
				$conflict = array();
				if (count($candidates) > 1) {
					$status = 'conflict';
					$conflict = array('reason' => 'Mehrere interne Spieler passen zur externen ID/Identität.', 'candidate_ids' => array_map(function($p){ return (int) $p['id']; }, $candidates));
				} elseif (count($candidates) === 1) {
					$internalId = (int) $candidates[0]['id'];
					$oldClubId = (int) $candidates[0]['verein_id'];
					$status = $oldClubId === (int) $club['id'] ? 'unchanged' : 'ready';
				}
				$changes = array(
					'type' => $status === 'new' ? 'new_player' : ($status === 'ready' ? 'club_change' : $status),
					'old_club_id' => $oldClubId, 'new_club_id' => (int) $club['id'],
					'old_club_name' => self::clubName($db, $oldClubId), 'new_club_name' => (string) $club['name'],
					'old_team_type' => count($candidates) === 1 ? (string) ($candidates[0]['team_type'] ?? 'first') : 'first',
					'old_player_status' => count($candidates) === 1 ? (string) ($candidates[0]['status'] ?? '1') : '1',
					'old_lending_owner_id' => count($candidates) === 1 ? (int) ($candidates[0]['lending_owner_id'] ?? 0) : 0,
					'old_lending_matches' => count($candidates) === 1 ? (int) ($candidates[0]['lending_matches'] ?? 0) : 0,
					'player_name' => (string) ($tmPlayer['full_name'] ?? ''), 'applied_player_id' => 0,
				);
				if ($includeLoanData && count($candidates) === 1 && $internalId > 0 && isset($clubLoans[$tmId])) {
					$loanSource = $clubLoans[$tmId];
					$lender = self::findClubByTmId($db, (int) $loanSource['lender_tm_id']);
					// The TM ID on old generated clubs can be absent or shared with a
					// linked team.  The arrival row also contains the lender's name, so
					// use that as a safe fallback for the main-club list.
					if (!$lender) {
						$nameKey = self::clubLookupKey((string) ($loanSource['lender_name'] ?? ''));
						$nameMatches = $nameKey !== '' && isset($clubsByTmName[$nameKey]) ? $clubsByTmName[$nameKey] : array();
						if (count($nameMatches) === 1) $lender = $nameMatches[0];
					}
					if ($lender && (int) ($candidates[0]['lending_owner_id'] ?? 0) < 1 && (int) $lender['id'] !== (int) $club['id']) {
							$status = 'loan_ready';
							$changes['type'] = 'real_life_loan';
							$changes['loan_lender_club_id'] = (int) $lender['id'];
							$changes['loan_lender_club_name'] = (string) $lender['name'];
							$changes['loan_seasons'] = 1;
							$changes['tm_history_url'] = (string) ($loanSource['url'] ?? '');
					}
				}
				if ($includeLoanData && isset($clubLoans[$tmId])) {
					$stats['loan_diagnostics'][] = array(
						'player' => (string) ($tmPlayer['full_name'] ?? ''), 'tm_player_id' => $tmId,
						'candidates' => count($candidates), 'internal_id' => $internalId,
						'lender' => (string) ($clubLoans[$tmId]['lender_name'] ?? ''),
						'lender_tm_id' => (int) ($clubLoans[$tmId]['lender_tm_id'] ?? 0),
						'result' => $status,
					);
				}
				$db->queryInsert(array(
					'queue_id' => (string) $queueId, 'source' => self::SOURCE, 'entity_type' => self::ENTITY,
					'external_id' => (string) $tmId, 'internal_type' => 'player', 'internal_id' => (string) $internalId,
					'status' => $status, 'match_confidence' => (string) $confidence,
					'match_key' => substr(self::identityKey((string) ($tmPlayer['full_name'] ?? ''), (string) ($tmPlayer['birthday'] ?? '')), 0, 190),
					'changes_json' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
					'conflict_json' => count($conflict) ? json_encode($conflict, JSON_UNESCAPED_UNICODE) : null,
					'raw_json' => json_encode($tmPlayer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
					'created_at' => (string) $now, 'updated_at' => (string) $now,
				), ImportGovernanceService::QUEUE_ITEM_TABLE);
				$stats['total']++;
				if ($status === 'ready') $stats['changed']++;
				elseif ($status === 'loan_ready') $stats['loans']++;
				elseif (isset($stats[$status])) $stats[$status]++;
			}
		}

		// Players still assigned to a checked club but absent from all checked TM
		// squads are only flagged. They are never deleted or made free agents.
		$checkedClubIds = array_map(function($c){ return (int) $c['id']; }, $tracked);
		foreach ($allInternal as $player) {
			$tmId = (int) ($player['transfermarkt_player_id'] ?? 0);
			if ($tmId < 1 || !in_array((int) $player['verein_id'], $checkedClubIds, true) || isset($seenExternal[(string) $tmId])) continue;
			$history = array();
			$historyError = '';
			// The fast loan scan deliberately uses only club pages. Avoid falling back to
			// one profile request per missing player in that mode.
			if (!$includeLoanData) {
				try {
					$history = TransfermarktImportService::fetchPlayerTransferHistory($tmId, array(
						'vorname' => (string) ($player['vorname'] ?? ''),
						'nachname' => (string) ($player['nachname'] ?? ''),
						'timeout' => 14,
					));
				} catch (Throwable $e) { $historyError = $e->getMessage(); }
			}
			$lastTransfer = count($history) ? $history[0] : array();
			$targetClub = !empty($lastTransfer['to_tm_id']) ? self::findClubByTmId($db, (int) $lastTransfer['to_tm_id']) : null;
			$changes = array(
				'type' => 'missing_from_roster',
				'old_club_id' => (int) $player['verein_id'],
				'old_club_name' => self::clubName($db, (int) $player['verein_id']),
				'old_team_type' => (string) ($player['team_type'] ?? 'first'),
				'old_player_status' => (string) ($player['status'] ?? '1'),
				'new_club_id' => $targetClub ? (int) $targetClub['id'] : 0,
				'new_club_name' => $targetClub ? (string) $targetClub['name'] : '',
				'player_name' => trim($player['vorname'] . ' ' . $player['nachname']),
				'tm_last_transfer' => $lastTransfer,
				'tm_history_url' => (string) ($lastTransfer['url'] ?? ('https://www.transfermarkt.de/transfers/spieler/' . $tmId)),
				'tm_history_error' => $historyError,
				'tm_history_checked_at' => time(),
			);
			$reason = count($lastTransfer)
				? ('Nicht mehr im geprüften TM-Kader. Letzter TM-Wechsel: ' . (string) ($lastTransfer['from_name'] ?? '?') . ' → ' . (string) ($lastTransfer['to_name'] ?? '?') . '.')
				: 'Nicht mehr im geprüften TM-Kader; Transferhistorie konnte nicht eindeutig gelesen werden. Keine automatische Änderung.';
			if ($targetClub) $reason .= ' Zielverein im WebSoccer gefunden.';
			$db->queryInsert(array(
				'queue_id' => (string) $queueId, 'source' => self::SOURCE, 'entity_type' => self::ENTITY,
				'external_id' => (string) $tmId, 'internal_type' => 'player', 'internal_id' => (string) ((int) $player['id']),
				'status' => 'unmapped', 'match_confidence' => '100', 'match_key' => '',
				'changes_json' => json_encode($changes, JSON_UNESCAPED_UNICODE),
				'conflict_json' => json_encode(array('reason' => $reason), JSON_UNESCAPED_UNICODE),
				'raw_json' => null, 'created_at' => (string) $now, 'updated_at' => (string) $now,
			), ImportGovernanceService::QUEUE_ITEM_TABLE);
			$stats['total']++; $stats['unmapped']++;
		}

		$db->queryUpdate(array(
			'status' => count($stats['club_errors']) ? 'preview_partial' : 'preview',
			'total_items' => (string) $stats['total'], 'new_count' => (string) $stats['new'],
			'changed_count' => (string) $stats['changed'], 'unmapped_count' => (string) $stats['unmapped'],
			'conflict_count' => (string) $stats['conflict'],
			'payload_json' => json_encode(array('season_id' => $seasonId, 'clubs' => $checkedClubIds, 'snapshot_created_at' => $now, 'include_loan_data' => (bool) $includeLoanData, 'club_errors' => $stats['club_errors'], 'loan_diagnostics' => $stats['loan_diagnostics'], 'loan_scan_counts' => $stats['loan_scan_counts']), JSON_UNESCAPED_UNICODE),
			'updated_at' => (string) time(),
		), ImportGovernanceService::QUEUE_TABLE, 'id = %d', $queueId);
		return array_merge($stats, array('queue_id' => $queueId));
	}

	public static function resolveUnmapped(DbConnection $db, $queueId, $itemId, $resolution, $targetClubId, $adminId, $adminName) {
		$queueId = (int) $queueId;
		$itemId = (int) $itemId;
		$resolution = strtolower(trim((string) $resolution));
		if (!in_array($resolution, array('move','keep','delete'), true)) throw new Exception('Unbekannte Entscheidung.');
		$r = $db->querySelect('*', ImportGovernanceService::QUEUE_ITEM_TABLE, "id = %d AND queue_id = %d AND status = 'unmapped'", array($itemId, $queueId), 1);
		$item = $r->fetch_array(); $r->free();
		if (!$item) throw new Exception('Der offene Abgang wurde nicht gefunden oder bereits entschieden.');
		$change = self::decode((string) $item['changes_json']);
		$playerId = (int) $item['internal_id'];
		$p = $db->querySelect('id,verein_id,team_type,status', 'spieler', 'id = %d', $playerId, 1);
		$player = $p->fetch_array(); $p->free();
		if (!$player) throw new Exception('Der interne Spieler existiert nicht mehr.');
		$change['old_club_id'] = isset($change['old_club_id']) ? (int) $change['old_club_id'] : (int) $player['verein_id'];
		$change['old_team_type'] = isset($change['old_team_type']) ? (string) $change['old_team_type'] : (string) $player['team_type'];
		$change['old_player_status'] = isset($change['old_player_status']) ? (string) $change['old_player_status'] : (string) $player['status'];
		$change['applied_player_id'] = $playerId;
		$change['manual_resolution'] = $resolution;
		$change['applied_at'] = time();
		$change['original_conflict'] = self::decode((string) ($item['conflict_json'] ?? ''));

		if ($resolution === 'move') {
			$targetClubId = (int) $targetClubId;
			$target = self::findClubById($db, $targetClubId);
			if (!$target) throw new Exception('Bitte einen gültigen Zielverein auswählen.');
			$teamType = self::normalizeTeamType((string) ($target['team_type'] ?? ''), (int) ($target['is_reserve'] ?? 0));
			$db->queryUpdate(array('verein_id' => (string) $targetClubId, 'team_type' => $teamType, 'status' => '1'), 'spieler', 'id = %d', $playerId);
			$change['new_club_id'] = $targetClubId;
			$change['new_club_name'] = (string) $target['name'];
			$change['new_team_type'] = $teamType;
			$status = 'applied';
			$summary = 'Spieler manuell dem realen Zielkader zugeordnet';
		} elseif ($resolution === 'delete') {
			// Keep the existing club reference because spieler.verein_id is protected
			// by a foreign key. status=0 removes the player from every active squad
			// view while retaining enough context for a safe rollback.
			$db->queryUpdate(array('status' => '0'), 'spieler', 'id = %d', $playerId);
			$status = 'applied';
			$summary = 'Spieler im Kader-Abgleich deaktiviert';
		} else {
			$status = 'ignored';
			$summary = 'Spieler bewusst im bisherigen Kader belassen';
		}

		$db->queryUpdate(array(
			'status' => $status,
			'changes_json' => json_encode($change, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'conflict_json' => null,
			'updated_at' => (string) time(),
		), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', $itemId);
		self::refreshQueue($db, $queueId);
		self::audit($db, $adminId, $adminName, 'tm.roster_sync.resolve', $queueId, $summary, array('item_id' => $itemId, 'player_id' => $playerId, 'resolution' => $resolution, 'target_club_id' => (int) $targetClubId), $resolution === 'delete' ? 'warn' : 'info');
		return array('resolution' => $resolution, 'player_id' => $playerId, 'target_club_id' => (int) $targetClubId);
	}

	public static function apply(DbConnection $db, $queueId, array $itemIds, $includeNew, $adminId, $adminName) {
		$queueId = (int) $queueId;
		$filter = count($itemIds) ? (' AND id IN (' . implode(',', array_map('intval', $itemIds)) . ')') : '';
		$res = $db->querySelect('*', ImportGovernanceService::QUEUE_ITEM_TABLE, 'queue_id = %d AND status IN (\'ready\',\'new\',\'loan_ready\')' . $filter . ' ORDER BY id', $queueId);
		$applied = 0; $skipped = 0; $failed = array();
		while ($item = $res->fetch_array()) {
			if ((string) $item['status'] === 'new' && !$includeNew) { $skipped++; continue; }
			try {
				$change = self::decode((string) $item['changes_json']);
				$playerId = (int) $item['internal_id'];
				if ($playerId>0 && ExternalPlayerIdentityService::ready($db)) {
					$raw=self::decode((string)$item['raw_json']);
					$identity=ExternalPlayerIdentityService::transfermarktImport($db,(int)$item['external_id'],
						(string)($raw['full_name']??''),(string)($raw['birthday']??''),'player',static fn()=>$playerId);
					if ($identity['status']==='conflict' || ($identity['scope']??'player')!=='player' || $identity['id']!==$playerId) {
						throw new Exception('Die Transfermarkt-Spielerzuordnung muss geprüft werden.');
					}
				}
				if ((string) $item['status'] === 'loan_ready') {
					if ($playerId < 1) throw new Exception('Interner Spieler für die Leihe fehlt.');
					self::applyRealLifeLoan($db, $playerId, $change);
				} elseif ((string) $item['status'] === 'ready') {
					if ($playerId < 1) throw new Exception('Interner Spieler fehlt.');
					$targetClub = self::findClubById($db, (int) $change['new_club_id']);
					if (!$targetClub) throw new Exception('Zielverein fehlt.');
					$db->queryUpdate(array(
						'verein_id' => (string) ((int) $change['new_club_id']),
						'team_type' => self::normalizeTeamType((string) ($targetClub['team_type'] ?? ''), (int) ($targetClub['is_reserve'] ?? 0)),
						'transfermarkt_player_id' => (string) ((int) $item['external_id']),
					), 'spieler', 'id = %d', $playerId);
				} else {
					$raw = self::decode((string) $item['raw_json']);
					$added = TransfermarktImportService::importSquadRowsIntoExistingClub($db, (int) $change['new_club_id'], array($raw), array('download_portraits' => true));
					if ($added < 1) throw new Exception('Spieler konnte nicht angelegt werden.');
					$playerId = self::findPlayerByExternalId($db, (int) $item['external_id']);
					if ($playerId < 1) throw new Exception('Neu angelegter Spieler konnte nicht wiedergefunden werden.');
				}
				$change['applied_player_id'] = $playerId;
				$change['applied_at'] = time();
				$db->queryUpdate(array('internal_id' => (string) $playerId, 'status' => 'applied', 'changes_json' => json_encode($change, JSON_UNESCAPED_UNICODE), 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', (int) $item['id']);
				self::upsertMapping($db, (int) $item['external_id'], $playerId, (int) $item['match_confidence'], (string) $item['match_key'], self::decode((string) $item['raw_json']));
				$applied++;
			} catch (Throwable $e) {
				$failed[] = (string) ($item['external_id'] ?? '') . ': ' . $e->getMessage();
				$db->queryUpdate(array('status' => 'conflict', 'conflict_json' => json_encode(array('reason' => $e->getMessage()), JSON_UNESCAPED_UNICODE), 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', (int) $item['id']);
			}
		}
		$res->free();
		self::refreshQueue($db, $queueId);
		self::audit($db, $adminId, $adminName, 'tm.roster_sync.apply', $queueId, 'Real-Life-Kaderabgleich angewendet', array('applied' => $applied, 'skipped' => $skipped, 'failed' => $failed));
		return array('applied' => $applied, 'skipped' => $skipped, 'failed' => $failed);
	}

	/** Apply every unambiguous real-life loan in a preview run. */
	public static function applyLoans(DbConnection $db, $queueId, $adminId, $adminName) {
		$itemIds = array();
		$res = $db->querySelect('id', ImportGovernanceService::QUEUE_ITEM_TABLE, "queue_id = %d AND status = 'loan_ready' ORDER BY id", (int) $queueId);
		while ($row = $res->fetch_array()) $itemIds[] = (int) $row['id'];
		$res->free();
		if (!count($itemIds)) throw new Exception('In dieser Vorschau gibt es keine noch nicht übernommenen TM-Leihen.');
		return self::apply($db, (int) $queueId, $itemIds, false, $adminId, $adminName);
	}

	public static function rollback(DbConnection $db, $queueId, $adminId, $adminName) {
		$queueId = (int) $queueId;
		$res = $db->querySelect('*', ImportGovernanceService::QUEUE_ITEM_TABLE, "queue_id = %d AND status IN ('applied','ignored') ORDER BY id DESC", $queueId);
		$restored = 0; $removed = 0; $failed = array();
		while ($item = $res->fetch_array()) {
			try {
				$change = self::decode((string) $item['changes_json']);
				$playerId = (int) ($change['applied_player_id'] ?? $item['internal_id']);
				if ((string) $item['status'] === 'ignored') {
					$db->queryUpdate(array('status' => 'rolled_back', 'conflict_json' => json_encode((array) ($change['original_conflict'] ?? array()), JSON_UNESCAPED_UNICODE), 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', (int) $item['id']);
					continue;
				}
				if ((string) ($change['type'] ?? '') === 'new_player') {
					$check = $db->querySelect('id,st_spiele,sa_spiele', 'spieler', 'id = %d', $playerId, 1);
					$p = $check->fetch_array(); $check->free();
					if ($p && ((int) $p['st_spiele'] > 0 || (int) $p['sa_spiele'] > 0)) throw new Exception('Neuer Spieler hat bereits Einsätze und wird nicht automatisch gelöscht.');
					$db->queryDelete('spieler', 'id = %d AND transfermarkt_player_id = %d', array($playerId, (int) $item['external_id']));
					$removed++;
				} else {
					$restore = array('verein_id' => (string) ((int) ($change['old_club_id'] ?? 0)));
					if (isset($change['old_team_type'])) $restore['team_type'] = self::normalizeTeamType((string) $change['old_team_type'], 0);
					if (isset($change['old_player_status'])) $restore['status'] = (string) $change['old_player_status'];
					if ((string) ($change['type'] ?? '') === 'real_life_loan') {
						$restore['lending_owner_id'] = (string) ((int) ($change['old_lending_owner_id'] ?? 0));
						$restore['lending_matches'] = (string) ((int) ($change['old_lending_matches'] ?? 0));
						$db->queryUpdate(array('status' => 'cancelled_tm_sync', 'resolved_ts' => (string) time()), 'player_loan_contract', "player_id = %d AND status = 'active'", $playerId);
					}
					$db->queryUpdate($restore, 'spieler', 'id = %d', $playerId);
					$restored++;
				}
				$db->queryUpdate(array('status' => 'rolled_back', 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', (int) $item['id']);
			} catch (Throwable $e) { $failed[] = (string) $item['external_id'] . ': ' . $e->getMessage(); }
		}
		$res->free();
		$db->queryUpdate(array('status' => count($failed) ? 'rollback_partial' : 'rolled_back', 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_TABLE, 'id = %d', $queueId);
		self::audit($db, $adminId, $adminName, 'tm.roster_sync.rollback', $queueId, 'Real-Life-Kaderabgleich zurückgesetzt', array('restored' => $restored, 'removed' => $removed, 'failed' => $failed), 'warn');
		return array('restored' => $restored, 'removed' => $removed, 'failed' => $failed);
	}

	public static function getRun(DbConnection $db, $queueId = 0, array $filters = array()) {
		if ((int) $queueId < 1) {
			$r = $db->querySelect('id', ImportGovernanceService::QUEUE_TABLE, 'source = \'transfermarkt\' AND entity_type = \'roster_sync\' ORDER BY id DESC', array(), 1);
			$row = $r->fetch_array(); $r->free(); $queueId = (int) ($row['id'] ?? 0);
		}
		if ((int) $queueId < 1) return array('queue' => null, 'items' => array(), 'summary' => array());
		$r = $db->querySelect('*', ImportGovernanceService::QUEUE_TABLE, 'id = %d', (int) $queueId, 1);
		$queue = $r->fetch_array(); $r->free();
		$where = 'I.queue_id = %d'; $params = array((int) $queueId);
		if (!empty($filters['status'])) { $where .= ' AND I.status = \'%s\''; $params[] = (string) $filters['status']; }
			if (!empty($filters['club_id'])) {
				// Avoid a hard dependency on MySQL JSON functions: changes_json is
				// MEDIUMTEXT on older installations.
				$where .= ' AND I.changes_json LIKE \'%s\'';
				$params[] = '%"new_club_id":' . (int) $filters['club_id'] . '%';
			}
		$r = $db->querySelect('I.*', ImportGovernanceService::QUEUE_ITEM_TABLE . ' I', $where . ' ORDER BY FIELD(I.status,\'loan_ready\',\'ready\',\'new\',\'conflict\',\'unmapped\',\'applied\',\'ignored\',\'unchanged\'),I.id', $params, 2500);
		$items = array();
		while ($row = $r->fetch_array()) {
			$row['changes'] = self::decode((string) $row['changes_json']);
			$row['conflict'] = self::decode((string) $row['conflict_json']);
			if ((string) $row['status'] === 'unmapped' && empty($row['changes']['tm_history_checked_at'])) {
				$row = self::enrichExistingUnmappedItem($db, $row);
			}
			$items[] = $row;
		}
		$r->free();
		return array('queue' => $queue, 'items' => $items, 'summary' => self::queueStatusCounts($db, (int) $queueId));
	}

	private static function loadInternalPlayers(DbConnection $db) {
		$out = array();
		$columns = 'id,vorname,nachname,geburtstag,verein_id,status,team_type,lending_owner_id,lending_matches';
		if (self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) $columns .= ',transfermarkt_player_id';
		$r = $db->querySelect($columns, 'spieler', 'status = \'1\'');
		while ($row = $r->fetch_array()) $out[] = $row;
		$r->free(); return $out;
	}

	/** Apply a reviewed TM loan without finance entries or an in-game transfer event. */
	private static function applyRealLifeLoan(DbConnection $db, $playerId, array $change) {
		$lenderId = (int) ($change['loan_lender_club_id'] ?? 0);
		$borrowerId = (int) ($change['new_club_id'] ?? 0);
		$seasons = max(1, min(2, (int) ($change['loan_seasons'] ?? 1)));
		if ($lenderId < 1 || $borrowerId < 1 || $lenderId === $borrowerId) throw new Exception('TM-Leihvereine sind nicht eindeutig zugeordnet.');
		$db->queryUpdate(array('status' => 'cancelled_tm_sync', 'resolved_ts' => (string) time()), 'player_loan_contract', "player_id = %d AND status = 'active'", $playerId);
		$db->queryUpdate(array('verein_id' => (string) $borrowerId, 'lending_owner_id' => (string) $lenderId, 'lending_matches' => (string) $seasons, 'lending_fee' => '0'), 'spieler', 'id = %d', $playerId);
		$db->queryInsert(array('player_id' => (string) $playerId, 'lender_team_id' => (string) $lenderId, 'borrower_team_id' => (string) $borrowerId, 'start_ts' => (string) time(), 'end_ts' => '0', 'loan_seasons' => (string) $seasons, 'loan_seasons_remaining' => (string) $seasons, 'season_ack' => '0', 'loan_fee' => '0', 'salary_share_lender_pct' => '0', 'min_play_pct' => '0', 'match_count_total' => '0', 'match_count_played' => '0', 'fee_refund_processed' => '0', 'buy_option_price' => '0', 'buy_option_installment_seasons' => '1', 'buy_obligation' => '0', 'buy_obligation_price' => '0', 'buy_obligation_installment_seasons' => '1', 'status' => 'active', 'created_ts' => (string) time(), 'resolved_ts' => '0'), 'player_loan_contract');
	}

	private static function enrichExistingUnmappedItem(DbConnection $db, array $item) {
		$change = isset($item['changes']) && is_array($item['changes']) ? $item['changes'] : self::decode((string) ($item['changes_json'] ?? ''));
		$playerId = (int) ($item['internal_id'] ?? 0);
		$r = $db->querySelect('id,vorname,nachname,verein_id,team_type,status', 'spieler', 'id = %d', $playerId, 1);
		$player = $r->fetch_array(); $r->free();
		if ($player) {
			$change['old_club_id'] = (int) $player['verein_id'];
			$change['old_club_name'] = self::clubName($db, (int) $player['verein_id']);
			$change['old_team_type'] = (string) ($player['team_type'] ?? 'first');
			$change['old_player_status'] = (string) ($player['status'] ?? '1');
			$change['player_name'] = trim((string) $player['vorname'] . ' ' . (string) $player['nachname']);
		}
		$tmId = (int) ($item['external_id'] ?? 0);
		$history = array(); $error = '';
		try { $history = TransfermarktImportService::fetchPlayerTransferHistory($tmId, array('vorname' => (string) ($player['vorname'] ?? ''), 'nachname' => (string) ($player['nachname'] ?? ''), 'timeout' => 14)); }
		catch (Throwable $e) { $error = $e->getMessage(); }
		$last = count($history) ? $history[0] : array();
		$target = !empty($last['to_tm_id']) ? self::findClubByTmId($db, (int) $last['to_tm_id']) : null;
		$change['tm_last_transfer'] = $last;
		$change['tm_history_url'] = (string) ($last['url'] ?? ('https://www.transfermarkt.de/transfers/spieler/' . $tmId));
		$change['tm_history_error'] = $error;
		$change['tm_history_checked_at'] = time();
		if ($target) { $change['new_club_id'] = (int) $target['id']; $change['new_club_name'] = (string) $target['name']; }
		$reason = count($last) ? ('Nicht mehr im geprüften TM-Kader. Letzter TM-Wechsel: ' . (string) ($last['from_name'] ?? '?') . ' → ' . (string) ($last['to_name'] ?? '?') . '.') : 'Nicht mehr im geprüften TM-Kader; Transferhistorie konnte nicht eindeutig gelesen werden.';
		if ($target) $reason .= ' Zielverein im WebSoccer gefunden.';
		$item['changes'] = $change;
		$item['conflict'] = array('reason' => $reason);
		$item['changes_json'] = json_encode($change, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$item['conflict_json'] = json_encode($item['conflict'], JSON_UNESCAPED_UNICODE);
		$db->queryUpdate(array('changes_json' => $item['changes_json'], 'conflict_json' => $item['conflict_json'], 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_ITEM_TABLE, 'id = %d', (int) $item['id']);
		return $item;
	}

	/**
	 * Older imports did not persist transfermarkt_player_id. Before creating the
	 * diff, backfill only exact name+birthday matches inside the same club.
	 */
	private static function backfillMissingExternalIds(DbConnection $db, array $tracked, $seasonId, array $wanted, array &$warnings) {
		$updated = 0;
		foreach ($tracked as $club) {
			if (count($wanted) && !in_array((int) $club['id'], $wanted, true)) continue;
			try { $squad = TransfermarktImportService::fetchCurrentSquadForClub((int) $club['transfermarkt_verein_id'], $seasonId); }
			catch (Throwable $e) { continue; }
			$players = array();
			$r = $db->querySelect('id,vorname,nachname,geburtstag,transfermarkt_player_id', 'spieler', 'verein_id = %d AND status = \'1\'', (int) $club['id']);
			while ($row = $r->fetch_array()) $players[] = $row;
			$r->free();
			foreach ($squad as $tmPlayer) {
				$tmId = (int) ($tmPlayer['tm_player_id'] ?? 0);
				if ($tmId < 1) continue;
				$matches = array();
				$key = self::identityKey((string) ($tmPlayer['full_name'] ?? ''), (string) ($tmPlayer['birthday'] ?? ''));
				foreach ($players as $player) {
					if ((int) ($player['transfermarkt_player_id'] ?? 0) > 0) continue;
					if (self::identityKey((string) $player['vorname'] . ' ' . (string) $player['nachname'], (string) ($player['geburtstag'] ?? '')) === $key) $matches[] = $player;
				}
				if (count($matches) === 1) {
					$db->queryUpdate(array('transfermarkt_player_id' => (string) $tmId), 'spieler', 'id = %d AND transfermarkt_player_id = 0', (int) $matches[0]['id']);
					$updated++;
				} elseif (count($matches) > 1) {
					$warnings[] = (string) $club['name'] . ': externe ID für ' . (string) ($tmPlayer['full_name'] ?? '') . ' nicht eindeutig.';
				}
			}
		}
		return $updated;
	}

	private static function identityKey($name, $birthday) {
		return FMInsideImportService::normalizeName((string) $name) . '|' . trim((string) $birthday);
	}

	private static function clubLookupKey($name) {
		$name = mb_strtolower(trim((string) $name), 'UTF-8');
		$name = str_replace(array('ä','ö','ü','ß'), array('ae','oe','ue','ss'), $name);
		return preg_replace('/[^a-z0-9]+/', '', $name);
	}

	private static function transfermarktCompetitionCode($country, $leagueName) {
		$country = strtolower(trim((string) $country));
		$leagueName = strtolower(trim((string) $leagueName));
		$codes = array(
			'deutschland' => array('3. liga' => 'L3', '2. bundesliga' => 'L2', 'bundesliga' => 'L1'),
			'england' => array('championship' => 'GB2', 'premier league' => 'GB1'),
			'spanien' => array('laliga2' => 'ES2', 'la liga 2' => 'ES2', 'laliga' => 'ES1', 'la liga' => 'ES1'),
			'italien' => array('serie b' => 'IT2', 'serie a' => 'IT1'),
			'frankreich' => array('ligue 2' => 'FR2', 'ligue 1' => 'FR1'),
			'niederlande' => array('eredivisie' => 'NL1'), 'belgien' => array('jupiler' => 'BE1'),
			'portugal' => array('liga portugal' => 'PO1', 'primeira' => 'PO1'),
			'österreich' => array('bundesliga' => 'A1'), 'schweiz' => array('super league' => 'C1'),
			'türkei' => array('süper lig' => 'TR1', 'super lig' => 'TR1'), 'schottland' => array('premiership' => 'SC1'),
		);
		if (isset($codes[$country])) foreach ($codes[$country] as $needle => $code) if (strpos($leagueName, $needle) !== false) return $code;
		return '';
	}

	private static function clubName(DbConnection $db, $clubId) {
		if ((int) $clubId < 1) return 'Vereinslos';
		$r = $db->querySelect('name', 'verein', 'id = %d', (int) $clubId, 1); $row = $r->fetch_array(); $r->free();
		return (string) ($row['name'] ?? ('ID ' . (int) $clubId));
	}

	private static function findClubByTmId(DbConnection $db, $tmClubId) {
		if ((int) $tmClubId < 1) return null;
		// A few legacy imports use the same TM ID for a main club and a linked team.
		// The loan must always be assigned to the actual first team; do not reject an
		// otherwise valid loan merely because such a duplicate exists.
		$r = $db->querySelect('id,name,team_type,is_reserve,parent_club_id,transfermarkt_verein_id', 'verein', "transfermarkt_verein_id = '%s' AND (parent_club_id IS NULL OR parent_club_id=0) ORDER BY (status='1') DESC, CASE WHEN team_type='first' OR team_type='' OR team_type IS NULL THEN 0 ELSE 1 END, id", (string) ((int) $tmClubId), 1);
		$row = $r->fetch_array(); $r->free();
		return $row ?: null;
	}

	private static function findClubById(DbConnection $db, $clubId) {
		if ((int) $clubId < 1) return null;
		$r = $db->querySelect('id,name,team_type,is_reserve,parent_club_id,transfermarkt_verein_id', 'verein', "id = %d AND status = '1'", (int) $clubId, 1);
		$row = $r->fetch_array(); $r->free(); return $row ?: null;
	}

	private static function normalizeTeamType($teamType, $isReserve) {
		$teamType = strtolower(trim((string) $teamType));
		if (!in_array($teamType, array('first','u23','u19','reserve'), true)) $teamType = ((int) $isReserve === 1) ? 'reserve' : 'first';
		return $teamType;
	}

	private static function findPlayerByExternalId(DbConnection $db, $externalId) {
		$r = $db->querySelect('id', 'spieler', 'transfermarkt_player_id = %d AND status = \'1\' ORDER BY id DESC', (int) $externalId, 1);
		$row = $r->fetch_array(); $r->free(); return (int) ($row['id'] ?? 0);
	}

	private static function upsertMapping(DbConnection $db, $externalId, $playerId, $confidence, $key, array $payload) {
		$sql = "INSERT INTO `" . ImportGovernanceService::MAPPING_TABLE . "` "
			. "(`source`,`entity_type`,`external_id`,`internal_type`,`internal_id`,`confidence`,`match_key`,`payload_json`,`created_at`,`updated_at`) VALUES ("
			. "'transfermarkt','player','" . $db->connection->real_escape_string((string) $externalId) . "','player'," . (int) $playerId . "," . (int) $confidence . ",'" . $db->connection->real_escape_string(substr((string) $key, 0, 190)) . "','" . $db->connection->real_escape_string(json_encode($payload, JSON_UNESCAPED_UNICODE)) . "'," . time() . "," . time() . ") "
			. "ON DUPLICATE KEY UPDATE internal_id=VALUES(internal_id),confidence=VALUES(confidence),match_key=VALUES(match_key),payload_json=VALUES(payload_json),updated_at=VALUES(updated_at)";
		$db->connection->query($sql);
	}

	private static function refreshQueue(DbConnection $db, $queueId) {
		$c = self::queueStatusCounts($db, $queueId);
		$unresolved = (int) ($c['ready'] ?? 0) + (int) ($c['new'] ?? 0) + (int) ($c['unmapped'] ?? 0) + (int) ($c['conflict'] ?? 0);
		$db->queryUpdate(array('status' => $unresolved > 0 ? 'partially_applied' : 'applied', 'applied_count' => (string) ($c['applied'] ?? 0), 'unmapped_count' => (string) ($c['unmapped'] ?? 0), 'conflict_count' => (string) ($c['conflict'] ?? 0), 'updated_at' => (string) time()), ImportGovernanceService::QUEUE_TABLE, 'id = %d', $queueId);
	}

	private static function queueStatusCounts(DbConnection $db, $queueId) {
		$out = array(); $r = $db->querySelect('status,COUNT(*) AS amount', ImportGovernanceService::QUEUE_ITEM_TABLE, 'queue_id = %d GROUP BY status', (int) $queueId);
		while ($row = $r->fetch_array()) $out[(string) $row['status']] = (int) $row['amount'];
		$r->free(); return $out;
	}

	private static function decode($json) { $v = json_decode((string) $json, true); return is_array($v) ? $v : array(); }

	private static function audit(DbConnection $db, $adminId, $adminName, $key, $queueId, $summary, array $payload, $severity = 'info') {
		try {
			if (!class_exists('AdminAuditLogService')) require_once dirname(__FILE__) . '/AdminAuditLogService.class.php';
			AdminAuditLogService::record($db, (int) $adminId, (string) $adminName, $key, 'tm_roster_sync', (string) $queueId, $summary, $payload, $severity);
		} catch (Throwable $e) {}
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$r = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string($table) . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$ok = $r && $r->num_rows > 0; if ($r) $r->free(); return $ok;
	}
}
