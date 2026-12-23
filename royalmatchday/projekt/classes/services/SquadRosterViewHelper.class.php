<?php
/******************************************************
 * Gemeinsame Kaderlisten-Logik (Filter, Karten-Anreicherung) für Profis, Reserve, Jugend.
 ******************************************************/

class SquadRosterViewHelper {

	/**
	 * @param WebSoccer $websoccer
	 * @param array<int,array<string,mixed>> $playersAll
	 * @return array{array<int,array<string,mixed>>,string|null}
	 */
	public static function applyPmAndSearchFilters($websoccer, array $playersAll) {
		$pmFilter = $websoccer->getRequestParameter('pm');
		$searchQ = strtolower((string) ($websoccer->getRequestParameter('sq') ? $websoccer->getRequestParameter('sq') : ''));
		$nationality = trim((string) $websoccer->getRequestParameter('nationality'));
		$contract = trim((string) $websoccer->getRequestParameter('contract'));
		$strengthBand = trim((string) $websoccer->getRequestParameter('strength_band'));
		$role = trim((string) $websoccer->getRequestParameter('role'));

		$filtered = $playersAll;
		$pmOut = null;
		if ($pmFilter !== null && strlen($pmFilter)) {
			$pmFilter = strtoupper($pmFilter);
			if ($pmFilter === 'MS') {
				$pmFilter = 'ST';
			}
			$pmOut = $pmFilter;
			$strikerMains = array('LS', 'MS', 'RS');
			$filtered = array_values(array_filter($filtered, function ($p) use ($pmFilter, $strikerMains) {
				$main = isset($p['position_main']) ? strtoupper(trim((string) $p['position_main'])) : '';
				$pos = isset($p['position']) ? (string) $p['position'] : '';
				if ($pmFilter === 'ST') {
					return in_array($main, $strikerMains, true) || ($main === '' && $pos === 'striker');
				}
				if ($pmFilter === 'TW') {
					return $main === 'T' || $pos === 'goaly';
				}
				return $main === $pmFilter;
			}));
		}
		if (strlen($searchQ)) {
			$filtered = array_values(array_filter($filtered, function ($p) use ($searchQ) {
				$fn = strtolower((string) (isset($p['firstname']) ? $p['firstname'] : ''));
				$ln = strtolower((string) (isset($p['lastname']) ? $p['lastname'] : ''));
				$pseudo = strtolower((string) (isset($p['pseudonym']) ? $p['pseudonym'] : ''));
				return (strpos($fn, $searchQ) !== false) || (strpos($ln, $searchQ) !== false)
					|| (strlen($pseudo) && strpos($pseudo, $searchQ) !== false)
					|| (strpos(trim($fn . ' ' . $ln), $searchQ) !== false);
			}));
		}
		if ($nationality !== '') {
			$filtered = array_values(array_filter($filtered, function ($p) use ($nationality) {
				return (string) ($p['player_nationality'] ?? $p['nation'] ?? '') === $nationality;
			}));
		}
		if ($contract !== '') {
			$filtered = array_values(array_filter($filtered, function ($p) use ($contract) {
				$seasons = max(0, (int) ($p['contract_matches'] ?? 0));
				if ($contract === 'expiring') return $seasons <= 0;
				if ($contract === '1') return $seasons === 1;
				if ($contract === '2') return $seasons === 2;
				if ($contract === '3plus') return $seasons >= 3;
				return true;
			}));
		}
		if ($strengthBand !== '') {
			$filtered = array_values(array_filter($filtered, function ($p) use ($strengthBand) {
				$s = (int) ($p['strength'] ?? 0);
				if ($strengthBand === 'under55') return $s < 55;
				if ($strengthBand === '55to69') return $s >= 55 && $s <= 69;
				if ($strengthBand === '70to79') return $s >= 70 && $s <= 79;
				if ($strengthBand === '80plus') return $s >= 80;
				return true;
			}));
		}
		if ($role !== '') {
			$filtered = array_values(array_filter($filtered, function ($p) use ($role) {
				return (string) ($p['squad_usage_role'] ?? 'provisional') === $role;
			}));
		}

		return array($filtered, $pmOut);
	}

	/**
	 * @param array<int,array<string,mixed>> $filtered
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichForCards(array $filtered, ?DbConnection $db = null) {
		$playersOut = array();
		if (class_exists('SquadPresentationService')) {
			foreach ($filtered as $p) {
				$p = SquadPresentationService::enrichSquadPlayer($p);
				if ($db !== null && class_exists('VeteranUiService')) {
					$p = VeteranUiService::enrichPlayerWithReputation($db, $p);
				}
				$playersOut[] = $p;
			}
		} else {
			$playersOut = $filtered;
		}
		return $playersOut;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function buildVeteranUiPayload(DbConnection $db, $proClubId, $reserveClubId = 0) {
		if (!class_exists('VeteranUiService')) {
			return array('enabled' => false, 'has_items' => false, 'squads' => array());
		}
		return VeteranUiService::buildManagerPayload($db, $proClubId, $reserveClubId);
	}

	/**
	 * @param array<int,array<string,mixed>> $playersAll
	 * @return array<string,mixed>
	 */
	public static function computeKpiAndSidebar(array $playersAll) {
		$playersTotal = count($playersAll);
		$squadKpi = $playersTotal && class_exists('SquadPresentationService')
			? SquadPresentationService::computeSquadKpis($playersAll)
			: array('count' => 0, 'avg_strength' => 0, 'avg_age' => 0, 'salary_season_total' => 0);
		$squadSidebar = ($playersTotal && class_exists('SquadPresentationService'))
			? SquadPresentationService::buildSidebarAggregates($playersAll)
			: array();
		return array('squad_kpi' => $squadKpi, 'squad_sidebar' => $squadSidebar, 'players_total' => $playersTotal);
	}

	/**
	 * Leihen + Positionsanpassung-Zähler (nur Profi-/Reserve-Spieler aus spieler).
	 *
	 * @param array<int,array<string,mixed>> $players
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichProfessionalPlayersWithLoanAndAdjust($db, array $players, $teamId, $currentSeasonId) {
		if ($teamId < 1 || !count($players)) {
			return $players;
		}
		$loanRows = array();
		$lres = $db->querySelect('L.*, LEN.name AS lender_team_name', 'player_loan_contract AS L INNER JOIN verein AS LEN ON LEN.id = L.lender_team_id',
			'L.status = \'active\' AND L.borrower_team_id = %d', $teamId);
		while ($loan = $lres->fetch_array()) {
			$loanRows[(int) $loan['player_id']] = $loan;
		}
		$lres->free();
		foreach ($players as $idx => $player) {
			$pid = isset($player['id']) ? (int) $player['id'] : 0;
			if ($pid > 0 && isset($loanRows[$pid])) {
				$players[$idx]['active_loan_contract_id'] = (int) $loanRows[$pid]['id'];
				$players[$idx]['loan_buy_option_price'] = (int) $loanRows[$pid]['buy_option_price'];
				$players[$idx]['loan_buy_option_installment_seasons'] = (int) (isset($loanRows[$pid]['buy_option_installment_seasons']) ? $loanRows[$pid]['buy_option_installment_seasons'] : 1);
				$players[$idx]['loan_buy_obligation'] = (string) $loanRows[$pid]['buy_obligation'];
				$players[$idx]['loan_buy_obligation_price'] = (int) $loanRows[$pid]['buy_obligation_price'];
				$players[$idx]['loan_seasons'] = (int) $loanRows[$pid]['loan_seasons'];
				$players[$idx]['loan_seasons_remaining'] = (int) ($loanRows[$pid]['loan_seasons_remaining'] ?? $loanRows[$pid]['loan_seasons']);
				$players[$idx]['loan_lender_team_name'] = (string) $loanRows[$pid]['lender_team_name'];
				$players[$idx]['loan_role'] = 'borrowed';
			}
			$players[$idx]['position_adjust_unlimited'] = true;
		}
		return $players;
	}

	/** Outgoing loans belong in the lender's management view although the player currently plays elsewhere. */
	public static function getOutgoingLoans($db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return array();

		/*
		 * The match rows are deliberately limited to the current borrower and to the
		 * beginning of the loan. This makes the lender's view follow the player,
		 * whether the borrower plays in an active or in a simulated background league.
		 */
		$sql = "SELECT
			L.player_id, L.loan_seasons_remaining, L.loan_seasons, L.start_ts, L.end_ts,
			L.buy_option_price,
			P.vorname, P.nachname, P.kunstname, P.picture, P.nation, P.age,
			P.position_main, P.w_staerke AS strength, P.marktwert AS marketvalue,
			P.strength_last_change,
			B.id AS borrower_team_id, B.name AS borrower_team_name, B.bild AS borrower_team_picture,
			G.id AS league_id, G.name AS league_name, G.land AS league_country,
			COALESCE(G.visibility_mode, 'active') AS league_visibility_mode,
			COALESCE(G.simulation_depth, 'full') AS league_simulation_depth,
			COUNT(DISTINCT M.id) AS appearances,
			SUM(CASE WHEN M.id IS NOT NULL AND R.feld IN ('1','Ausgewechselt') THEN 1 ELSE 0 END) AS starts,
			SUM(CASE WHEN M.id IS NOT NULL AND R.feld = 'Ersatzbank' AND R.minuten_gespielt > 0 THEN 1 ELSE 0 END) AS substitute_appearances,
			SUM(CASE WHEN M.id IS NOT NULL THEN COALESCE(R.minuten_gespielt, 0) ELSE 0 END) AS minutes_played,
			SUM(CASE WHEN M.id IS NOT NULL THEN COALESCE(R.tore, 0) ELSE 0 END) AS goals,
			SUM(CASE WHEN M.id IS NOT NULL THEN COALESCE(R.assists, 0) ELSE 0 END) AS assists,
			AVG(CASE WHEN M.id IS NOT NULL AND R.minuten_gespielt > 0 AND R.note > 0 THEN R.note ELSE NULL END) AS average_rating,
			SUM(CASE WHEN M.id IS NOT NULL AND P.position_main = 'T' AND R.minuten_gespielt > 0
				AND ((M.home_verein = B.id AND M.gast_tore = 0) OR (M.gast_verein = B.id AND M.home_tore = 0))
				THEN 1 ELSE 0 END) AS clean_sheets
			FROM player_loan_contract AS L
			INNER JOIN spieler AS P ON P.id = L.player_id
			INNER JOIN verein AS B ON B.id = L.borrower_team_id
			LEFT JOIN liga AS G ON G.id = B.liga_id
			LEFT JOIN spiel_berechnung AS R ON R.spieler_id = P.id AND R.team_id = B.id
			LEFT JOIN spiel AS M ON M.id = R.spiel_id
				AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND M.datum >= L.start_ts
			WHERE L.status = 'active' AND L.lender_team_id = " . $teamId . "
			GROUP BY L.id
			ORDER BY P.nachname, P.vorname";
		$res = @$db->connection->query($sql);
		if (!$res) return array();

		$items = array();
		while ($row = $res->fetch_array(MYSQLI_ASSOC)) {
			$visibility = strtolower(trim((string) ($row['league_visibility_mode'] ?? 'active')));
			$depth = strtolower(trim((string) ($row['league_simulation_depth'] ?? 'full')));
			$hasDetailedSimulation = $visibility === 'active'
				|| ($visibility === 'background' && in_array($depth, array('full', 'detail', 'detailed', 'player'), true));
			$row['stats_available'] = $hasDetailedSimulation;
			$row['is_background_league'] = ($visibility === 'background');
			$row['is_goalkeeper'] = strtoupper((string) ($row['position_main'] ?? '')) === 'T';
			$row['display_name'] = trim((string) ($row['kunstname'] ?? ''));
			if ($row['display_name'] === '') {
				$row['display_name'] = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
			}
			$row['nation_filename'] = class_exists('PlayersDataService')
				? PlayersDataService::getFlagFilename((string) ($row['nation'] ?? ''))
				: (string) ($row['nation'] ?? '');
			$row['stats_message'] = $hasDetailedSimulation
				? ''
				: 'Liga wird derzeit ohne Spielerdetail-Simulation geführt.';
			$items[] = $row;
		}
		$res->free();
		return $items;
	}

	/**
	 * Positionsanpassung-Zähler für Jugendspieler (youthplayer).
	 *
	 * @param array<int,array<string,mixed>> $players
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichYouthPlayersWithAdjust($db, array $players, $teamId, $currentSeasonId) {
		if ($teamId < 1 || !count($players)) {
			return $players;
		}
		foreach ($players as $idx => $player) {
			$players[$idx]['position_adjust_unlimited'] = true;
			$onMarket = ((int) ($player['transfer_fee'] ?? 0) > 0)
				|| ((string) ($player['loan_market_enabled'] ?? '0') === '1');
			$players[$idx]['transfermarket'] = $onMarket ? 1 : 0;
			$players[$idx]['lending_owner_id'] = 0;
		}
		return $players;
	}

	public static function ensureYouthPositionAdjustColumns($db) {
		if (class_exists('DatabaseMigrationService') && $db instanceof DbConnection && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('YouthPlayersDataService')) {
			YouthPlayersDataService::ensureSchema($db);
		}
	}

	public static function ensurePositionAdjustColumns($db) {
		if (class_exists('DatabaseMigrationService') && $db instanceof DbConnection && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$res1 = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'position_change_saison_id'");
		$hasSeason = ($res1 && $res1->num_rows > 0);
		if ($res1) {
			$res1->free();
		}
		if (!$hasSeason) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `position_change_saison_id` int(10) NOT NULL DEFAULT 0");
		}

		$res2 = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'position_change_count'");
		$hasCount = ($res2 && $res2->num_rows > 0);
		if ($res2) {
			$res2->free();
		}
		if (!$hasCount) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `position_change_count` tinyint(3) unsigned NOT NULL DEFAULT 0");
		}
	}

	public static function getCurrentSeasonId($db) {
		if (class_exists('ClubWorldRankingService')) {
			$sid = (int) ClubWorldRankingService::getCurrentSeasonId($db);
			if ($sid > 0) {
				return $sid;
			}
		}
		$res = $db->querySelect('MAX(id) AS sid', 'saison', '1=1');
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return max(1, (int) ($row['sid'] ?? 1));
	}

	/**
	 * @param array<string,mixed> $players
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichWithPositionAdjustOptions(array $players) {
		foreach ($players as $idx => $player) {
			$players[$idx]['position_adjust_options'] = self::getPositionAdjustDirections($player);
		}
		return $players;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<int,array{dir:string,message_id:string}>
	 */
	public static function getPositionAdjustDirections(array $player) {
		$normalize = function ($pos) {
			$pos = strtoupper(trim((string) $pos));
			if ($pos === 'LA') {
				return 'LS';
			}
			if ($pos === 'RA') {
				return 'RS';
			}
			return $pos;
		};
		$has = function ($code) use ($player, $normalize) {
			$code = $normalize($code);
			foreach (array('position_main', 'position_second', 'position_third') as $key) {
				$current = $normalize($player[$key] ?? '');
				if ($current === $code
						|| (in_array($current, array('LM', 'LS'), true) && in_array($code, array('LM', 'LS'), true))
						|| (in_array($current, array('RM', 'RS'), true) && in_array($code, array('RM', 'RS'), true))) {
					return true;
				}
			}
			return false;
		};

		$options = array();
		$mainRaw = strtoupper(trim((string) ($player['position_main'] ?? '')));
		$main = $normalize($mainRaw);

		$push = function ($dir, $messageId) use (&$options) {
			foreach ($options as $opt) {
				if ($opt['dir'] === $dir) {
					return;
				}
			}
			$options[] = array('dir' => $dir, 'message_id' => $messageId);
		};

		if ($main === 'LV') {
			$push('lv_to_lm', 'myteam_position_adjust_lv_to_lm');
		} elseif ($mainRaw === 'LA' || $main === 'LS') {
			$push('la_to_lm', 'myteam_position_adjust_la_to_lm');
		} elseif ($main === 'LM') {
			$push('lm_to_lv', 'myteam_position_adjust_lm_to_lv');
			$push('lm_to_la', 'myteam_position_adjust_lm_to_la');
		} elseif ($has('LV')) {
			$push('lv_to_lm', 'myteam_position_adjust_lv_to_lm');
		} elseif ($has('LM')) {
			$push('lm_to_lv', 'myteam_position_adjust_lm_to_lv');
		}
		if ($main === 'RV') {
			$push('rv_to_rm', 'myteam_position_adjust_rv_to_rm');
		} elseif ($mainRaw === 'RA' || $main === 'RS') {
			$push('ra_to_rm', 'myteam_position_adjust_ra_to_rm');
		} elseif ($main === 'RM') {
			$push('rm_to_rv', 'myteam_position_adjust_rm_to_rv');
			$push('rm_to_ra', 'myteam_position_adjust_rm_to_ra');
		} elseif ($has('RV')) {
			$push('rv_to_rm', 'myteam_position_adjust_rv_to_rm');
		} elseif ($has('RM')) {
			$push('rm_to_rv', 'myteam_position_adjust_rm_to_rv');
		}

		return $options;
	}
}
