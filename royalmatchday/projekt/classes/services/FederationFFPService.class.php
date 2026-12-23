<?php

class FederationFFPService {
	private const T_AUDIT = 'federation_ffp_audit';
	private const T_BLOCK = 'federation_ffp_transfer_block';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_AUDIT . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`league_id` int(10) NOT NULL DEFAULT 0,
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`check_phase` varchar(20) NOT NULL DEFAULT 'season_start',
				`income_total` int(11) NOT NULL DEFAULT 0,
				`expense_total` int(11) NOT NULL DEFAULT 0,
				`transfer_balance` int(11) NOT NULL DEFAULT 0,
				`account_balance` int(11) NOT NULL DEFAULT 0,
				`ffp_balance` int(11) NOT NULL DEFAULT 0,
				`status` varchar(16) NOT NULL DEFAULT 'ok',
				`risk_level` tinyint(3) NOT NULL DEFAULT 0,
				`sanctions` varchar(255) NOT NULL DEFAULT '',
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ffp_team` (`team_id`,`created_at`),
				KEY `idx_ffp_league` (`league_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_BLOCK . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`reason` varchar(120) NOT NULL DEFAULT '',
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`created_at` int(11) NOT NULL DEFAULT 0,
				`until_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ffp_block_team` (`team_id`,`active`,`until_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	public static function runSeasonStartChecks(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId) {
		self::runChecks($websoccer, $db, (int) $seasonId, (int) $leagueId, 'season_start');
	}

	public static function runSeasonEndChecks(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, bool $transactional = false) {
		self::runChecks($websoccer, $db, (int) $seasonId, (int) $leagueId, 'season_end', $transactional);
	}

	private static function runChecks(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, $phase, bool $transactional = false) {
		self::ensureSchema($db);
		if (!class_exists('FederationDataService')) {
			return;
		}
		FederationDataService::bootstrap($db);
		if (class_exists('FinanceCategoriesDataService')) {
			FinanceCategoriesDataService::ensureSchema($db);
		}
		$teams = $db->querySelect('id,name,finanz_budget', 'verein', 'liga_id = %d AND status = 1', (int) $leagueId);
		$now = getNowAsTimestamp();
		$range = self::resolveSeasonTimeWindow($db, (int) $seasonId);
		$finance = new FinanceSeasonViewService($db, $websoccer, I18n::getInstance(getConfig('supported_languages')));
		$period = [];
		foreach ($finance->seasons(0, (int) $leagueId) as $item) {
			if ((int) $item['id'] !== (int) $seasonId) continue;
			$period = $item;
			if ($item['start']) $range['start'] = $item['start'];
			$range['end'] = $now;
			break;
		}
		while ($team = $teams->fetch_array()) {
			$teamId = (int) ($team['id'] ?? 0);
			if ($teamId < 1) {
				continue;
			}
			$fedNat = self::federationIdByLeague($db, (int) $leagueId, false);
			$fedInt = self::federationIdByLeague($db, (int) $leagueId, true);
			$federationId = self::teamHasInternationalMatchesInRange($db, $teamId, $range['start'], $range['end']) ? $fedInt : $fedNat;
			if ($federationId < 1) {
				$federationId = $fedNat;
			}
			$rules = FederationDataService::getFederationRulesByFederationId($db, (int) $federationId);
			$warn = (int) ($rules['ffp_warn_balance_eur'] ?? -5000000);
			$critical = (int) ($rules['ffp_critical_balance_eur'] ?? -15000000);
			$extreme = (int) ($rules['ffp_extreme_balance_eur'] ?? -30000000);
			$fine = max(0, (int) ($rules['ffp_fine_amount_eur'] ?? 1500000));
			$pts = max(0, (int) ($rules['ffp_points_deduction'] ?? 3));
			$blockDays = max(1, (int) ($rules['ffp_transfer_block_days'] ?? 30));
			$scope = $period ? $finance->scope($period, [$teamId]) : null;
			$score = self::computeTeamFfp($db, $teamId, $range['start'], $range['end'], $scope);
			$score['account_balance'] = (int) ($team['finanz_budget'] ?? 0);
			$status = 'ok';
			$riskLevel = 0;
			$sanctions = array();
			if ($score['ffp_balance'] < $extreme || $score['account_balance'] < -20000000) {
				$status = 'extreme';
				$riskLevel = 4;
				$sanctions[] = 'warning';
				$sanctions[] = 'fine';
				$sanctions[] = 'transfer_block';
				$sanctions[] = 'points';
				$sanctions[] = 'competition_exclusion';
				$sanctions[] = 'forced_admin';
			} elseif ($score['ffp_balance'] < $critical) {
				$status = 'critical';
				$riskLevel = 3;
				$sanctions[] = 'warning';
				$sanctions[] = 'fine';
				$sanctions[] = 'transfer_block';
				$sanctions[] = 'points';
			} elseif ($score['ffp_balance'] < $warn) {
				$status = 'warning';
				$riskLevel = 2;
				$sanctions[] = 'warning';
				$sanctions[] = 'fine';
			} else {
				$status = 'ok';
				$riskLevel = 0;
			}
			self::persistAudit($db, array(
				'season_id' => $seasonId, 'league_id' => $leagueId, 'federation_id' => $federationId, 'team_id' => $teamId,
				'check_phase' => $phase, 'income_total' => $score['income_total'], 'expense_total' => $score['expense_total'],
				'transfer_balance' => $score['transfer_balance'], 'account_balance' => $score['account_balance'],
				'ffp_balance' => $score['ffp_balance'], 'status' => $status, 'risk_level' => $riskLevel,
				'sanctions' => implode(',', $sanctions), 'created_at' => $now
			));
			self::emitStatusMessages($db, $federationId, $leagueId, $teamId, (string) ($team['name'] ?? ''), $status, $score['ffp_balance']);
			if (in_array('fine', $sanctions, true) && $fine > 0) {
				BankAccountDataService::debitAmount($websoccer, $db, $teamId, $fine, 'ffp_fine_subject', getConfig('projectname'),0,0,$transactional);
			}
			if ($phase === 'season_end' && in_array('transfer_block', $sanctions, true)) {
				self::upsertTransferBlock($db, $teamId, $federationId, 'FFP', $now + ($blockDays * 86400));
			}
			if ($status === 'ok') {
				self::deactivateTransferBlock($db, $teamId);
			}
			if (in_array('points', $sanctions, true) && $pts > 0) {
				$current = 0;
				$rp = $db->querySelect('sa_punkte', 'verein', 'id = %d', $teamId, 1);
				$rowP = $rp->fetch_array();
				$rp->free();
				if ($rowP) $current = (int) ($rowP['sa_punkte'] ?? 0);
				$db->queryUpdate(array('sa_punkte' => (string) ($current - $pts)), 'verein', 'id = %d', $teamId);
				if (class_exists('FederationDataService')) {
					FederationDataService::emitAssociationMessage($db, array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
						'sportgericht_points', 'de', array('ma1' => (string) ($team['name'] ?? ''), 'punkte' => $pts, 'liga' => ''), 'sportgericht');
				}
			}
			if (in_array('competition_exclusion', $sanctions, true) && self::tableExists($db, 'federation_international_block')) {
				$db->queryInsert(array(
					'team_id' => (string) $teamId,
					'source_season_id' => (string) $seasonId,
					'source_league_id' => (string) $leagueId,
					'created_at' => (string) $now,
					'consumed' => '0'
				), 'federation_international_block');
				if (class_exists('FederationDataService')) {
					FederationDataService::addSocialEvent($db, $fedInt, 'competition_excluded', 'UEFA: Wettbewerbs-Ausschluss',
						(string) ($team['name'] ?? '') . ' wird wegen FFP-Verstoß vom internationalen Wettbewerb ausgeschlossen.');
				}
			}
			if ($phase === 'season_end' && $status === 'extreme') {
				self::applyForcedRelegationForExtremeFfp($db, $federationId, $teamId, (string) ($team['name'] ?? ''), (int) $leagueId);
			}
		}
		$teams->free();
	}

	
	public static function getSeasonView(DbConnection $db, int $teamId, array $season, string $scope, int $balance): array {
		$ids = implode(',', SeasonCycleService::seasonIds($db, (int) $season['id']));
		$res = $db->querySelect('*', self::T_AUDIT, "team_id = %d AND season_id IN ($ids) ORDER BY id DESC", [$teamId]);
		$reports = $res->fetch_all(MYSQLI_ASSOC);
		$res->free();
		$official = $reports[0] ?? [];
		if ($season['closed']) {
			foreach ($reports as $report) {
				if ($report['check_phase'] === 'season_end') return $report + ['reports'=>$reports];
			}
			return ['reports'=>$reports];
		}
		$league = $db->querySelect('liga_id', 'verein', 'id=%d', [$teamId], 1);
		$leagueId = (int) ($league->fetch_assoc()['liga_id'] ?? 0);
		$league->free();
		$federation = self::federationIdByLeague($db, $leagueId, false);
		$now = getNowAsTimestamp();
		if ($season['start'] && self::teamHasInternationalMatchesInRange($db, $teamId, $season['start'], $now)) {
			$federation = self::federationIdByLeague($db, $leagueId, true) ?: $federation;
		}
		if (!$federation || !$season['start']) return ['reports'=>$reports];
		$rules = FederationDataService::getFederationRulesByFederationId($db, $federation);
		$live = self::computeTeamFfp($db, $teamId, $season['start'], $now, $scope);
		$warn = (int) ($rules['ffp_warn_balance_eur'] ?? -5000000);
		$critical = (int) ($rules['ffp_critical_balance_eur'] ?? -15000000);
		$extreme = (int) ($rules['ffp_extreme_balance_eur'] ?? -30000000);
		$net = $live['ffp_balance'];
		$status = 'ok';
		if ($net < $extreme || $balance < -20000000) $status = 'extreme';
		elseif ($net < $critical) $status = 'critical';
		elseif ($net < $warn) $status = 'warning';
		return $live + ['status'=>$status, 'is_live'=>1, 'reports'=>$reports, 'warn'=>$warn,
			'critical'=>$critical, 'extreme'=>$extreme, 'sanctions'=>$official['sanctions'] ?? ''];
	}

	private static function computeTeamFfp(DbConnection $db, $teamId, $startTs, $endTs, ?string $scope = null) {
		$income = 0;
		$expense = 0;
		$transferBalance = 0;
		$wages = 0;
		$q = $db->querySelect('betrag,finance_category,verwendung', 'konto', ($scope ?? 'verein_id = %d AND datum >= %d AND datum <= %d'), $scope === null ? array((int) $teamId, (int) $startTs, (int) $endTs) : []);
		while ($row = $q->fetch_array()) {
			$amount = (int) ($row['betrag'] ?? 0);
			$cat = (string) ($row['finance_category'] ?? '');
			$subject = strtolower(trim((string) ($row['verwendung'] ?? '')));
			if ($amount >= 0) $income += $amount; else $expense += abs($amount);
			if ($amount < 0 && ($cat === 'wages' || FinanceCategoriesDataService::mapSubjectToCategory($subject, $amount) === 'wages')) $wages -= $amount;
			$isTransfer = (strpos($cat, 'transfer_') === 0)
				|| (strpos($subject, 'transfer_') === 0)
				|| (strpos($subject, 'directtransfer_') === 0)
				|| (strpos($subject, 'lending_') === 0)
				|| (strpos($subject, 'loan_') === 0);
			if ($isTransfer) {
				$transferBalance += $amount;
			}
		}
		$q->free();
		return array(
			'income_total' => $income,
			'expense_total' => $expense,
			'transfer_balance' => $transferBalance,
			'wageRatio' => $income > 0 ? 100 * $wages / $income : null,
			'ffp_balance' => $income - $expense
		);
	}

	private static function resolveSeasonTimeWindow(DbConnection $db, $seasonId) {
		$start = strtotime(date('Y-01-01 00:00:00'));
		$end = getNowAsTimestamp();
		if ((int) $seasonId > 0) {
			$r = $db->querySelect('MIN(datum) AS start_ts, MAX(datum) AS end_ts', 'spiel', 'saison_id = %d', (int) $seasonId, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				$start = max(1, (int) ($row['start_ts'] ?? $start));
				$end = max($start, (int) ($row['end_ts'] ?? $end));
			}
		}
		$now = getNowAsTimestamp();
		// If schedule dates are only in the future, keep a live window from current year start.
		if ($start > $now) {
			$start = strtotime(date('Y-01-01 00:00:00'));
			$end = $now;
		} else {
			$end = min($end, $now);
		}
		return array('start' => $start, 'end' => $end);
	}

	private static function teamHasInternationalMatchesInRange(DbConnection $db, $teamId, $startTs, $endTs) {
		$r = $db->querySelect('COUNT(*) AS c', 'spiel',
			'(home_verein = %d OR gast_verein = %d) AND datum >= %d AND datum <= %d AND (spieltyp = \'Champions League\' OR spieltyp = \'Europa League\')',
			array((int) $teamId, (int) $teamId, (int) $startTs, (int) $endTs), 1);
		$row = $r->fetch_array();
		$r->free();
		return ((int) ($row['c'] ?? 0) > 0);
	}

	private static function federationIdByLeague(DbConnection $db, $leagueId, $international) {
		if (!class_exists('FederationDataService')) return 0;
		$assoc = FederationDataService::getResponsibleAssociation($db, array(
			'league_id' => (int) $leagueId,
			'scope' => $international ? 'international' : 'national'
		));
		return (int) ($assoc['primary']['id'] ?? 0);
	}

	private static function emitStatusMessages(DbConnection $db, $federationId, $leagueId, $teamId, $teamName, $status, $balance) {
		if (!class_exists('FederationDataService')) return;
		if ($status === 'ok') {
			FederationDataService::addSocialEvent($db, $federationId, 'ffp_ok', 'Financial Fairplay', $teamName . ' erfuellt die FFP-Vorgaben (Saldo: ' . (int) $balance . ' EUR).');
			return;
		}
		if ($status === 'warning') {
			FederationDataService::addSocialEvent($db, $federationId, 'ffp_warning', 'Financial Fairplay Warnung', 'Der Verband warnt ' . $teamName . ' wegen finanzieller Unregelmaessigkeiten.');
		} elseif ($status === 'critical') {
			FederationDataService::addSocialEvent($db, $federationId, 'ffp_critical', 'Financial Fairplay kritisch', 'Der Verband leitet wegen FFP-Verstoß Sanktionen gegen ' . $teamName . ' ein.');
		} else {
			FederationDataService::addSocialEvent($db, $federationId, 'ffp_extreme', 'Financial Fairplay extrem', 'Der Verband greift bei ' . $teamName . ' wegen massiver FFP-Verstöße ein.');
		}
		FederationDataService::emitAssociationMessage($db, array('league_id' => $leagueId, 'club_id' => $teamId, 'scope' => 'national'),
			'investigation', 'de', array('ma1' => $teamName, 'liga' => ''), 'social');
	}

	private static function persistAudit(DbConnection $db, array $cols) {
		$db->queryInsert(array(
			'season_id' => (string) (int) ($cols['season_id'] ?? 0),
			'league_id' => (string) (int) ($cols['league_id'] ?? 0),
			'federation_id' => (string) (int) ($cols['federation_id'] ?? 0),
			'team_id' => (string) (int) ($cols['team_id'] ?? 0),
			'check_phase' => substr((string) ($cols['check_phase'] ?? 'season_start'), 0, 20),
			'income_total' => (string) (int) ($cols['income_total'] ?? 0),
			'expense_total' => (string) (int) ($cols['expense_total'] ?? 0),
			'transfer_balance' => (string) (int) ($cols['transfer_balance'] ?? 0),
			'account_balance' => (string) (int) ($cols['account_balance'] ?? 0),
			'ffp_balance' => (string) (int) ($cols['ffp_balance'] ?? 0),
			'status' => substr((string) ($cols['status'] ?? 'ok'), 0, 16),
			'risk_level' => (string) (int) ($cols['risk_level'] ?? 0),
			'sanctions' => substr((string) ($cols['sanctions'] ?? ''), 0, 255),
			'created_at' => (string) (int) ($cols['created_at'] ?? getNowAsTimestamp())
		), self::T_AUDIT);
	}

	private static function upsertTransferBlock(DbConnection $db, $teamId, $federationId, $reason, $untilTs) {
		$existing = $db->querySelect('id', self::T_BLOCK, 'team_id = %d AND active = 1', (int) $teamId, 1);
		$row = $existing->fetch_array();
		$existing->free();
		if ($row) {
			$db->queryUpdate(array(
				'federation_id' => (string) (int) $federationId,
				'reason' => substr((string) $reason, 0, 120),
				'until_ts' => (string) (int) $untilTs
			), self::T_BLOCK, 'id = %d', (int) $row['id']);
			return;
		}
		$db->queryInsert(array(
			'team_id' => (string) (int) $teamId,
			'federation_id' => (string) (int) $federationId,
			'reason' => substr((string) $reason, 0, 120),
			'active' => '1',
			'created_at' => (string) getNowAsTimestamp(),
			'until_ts' => (string) (int) $untilTs
		), self::T_BLOCK);
	}

	private static function deactivateTransferBlock(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return;
		}
		$db->queryUpdate(array('active' => '0'), self::T_BLOCK, 'team_id = %d AND active = 1', $teamId);
	}

	private static function applyForcedRelegationForExtremeFfp(DbConnection $db, $federationId, $teamId, $teamName, $sourceLeagueId) {
		$source = $db->querySelect('id,name,land,country_code', 'liga', 'id = %d', (int) $sourceLeagueId, 1);
		$src = $source->fetch_array();
		$source->free();
		if (!$src) {
			return;
		}
		$sourceName = strtolower((string) ($src['name'] ?? ''));
		$isTopTwo = (strpos($sourceName, '1') !== false || strpos($sourceName, '2') !== false);
		if (!$isTopTwo) {
			return;
		}
		$countryCode = (string) ($src['country_code'] ?? '');
		$land = (string) ($src['land'] ?? '');
		$where = '';
		$params = array();
		if (strlen($countryCode)) {
			$where = "country_code = '%s' AND LOWER(name) LIKE '%%3%%'";
			$params = array($countryCode);
		} else {
			$where = "land = '%s' AND LOWER(name) LIKE '%%3%%'";
			$params = array($land);
		}
		$targetRes = $db->querySelect('id,name', 'liga', $where, $params, 1);
		$target = $targetRes->fetch_array();
		$targetRes->free();
		if (!$target) {
			return;
		}
		$targetLeagueId = (int) ($target['id'] ?? 0);
		if ($targetLeagueId < 1 || $targetLeagueId === (int) $sourceLeagueId) {
			return;
		}
		$db->queryUpdate(array(
			'liga_id' => (string) $targetLeagueId,
			'sa_tore' => '0',
			'sa_gegentore' => '0',
			'sa_spiele' => '0',
			'sa_siege' => '0',
			'sa_niederlagen' => '0',
			'sa_unentschieden' => '0',
			'sa_punkte' => '0'
		), 'verein', 'id = %d', (int) $teamId);
		if (class_exists('FederationDataService')) {
			FederationDataService::addSocialEvent(
				$db,
				(int) $federationId,
				'ffp_forced_relegation',
				'Financial Fairplay: Zwangsabstieg',
				$teamName . ' wird wegen schwerem FFP-Verstoß in die 3. Liga versetzt.'
			);
		}
	}

	public static function isTransferBlocked(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) return false;
		$now = getNowAsTimestamp();
		$db->connection->query("UPDATE `" . self::T_BLOCK . "` SET active = 0 WHERE active = 1 AND until_ts > 0 AND until_ts < " . (int) $now);
		$live = self::getLatestStatusForTeam($db, $teamId);
		if (is_array($live) && isset($live['status']) && (string) $live['status'] === 'ok') {
			self::deactivateTransferBlock($db, $teamId);
			return false;
		}
		$r = $db->querySelect('id', self::T_BLOCK, 'team_id = %d AND active = 1 AND (until_ts = 0 OR until_ts >= %d)', array($teamId, $now), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function getLatestStatusForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', self::T_AUDIT, 'team_id = %d ORDER BY id DESC', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			// No federation audit row yet (e.g. FFP checks never ran after install). Still show a live window from konto.
			return self::buildLiveFfpStatusWithoutAudit($db, (int) $teamId);
		}

		$teamId = (int) $teamId;
		$seasonId = (int) ($row['season_id'] ?? 0);
		$federationId = (int) ($row['federation_id'] ?? 0);
		$range = self::resolveSeasonTimeWindow($db, $seasonId);
		$range['end'] = getNowAsTimestamp();
		$live = self::computeTeamFfp($db, $teamId, (int) $range['start'], (int) $range['end']);
		$accountBalance = 0;
		$rb = $db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
		$rowBudget = $rb->fetch_array();
		$rb->free();
		if ($rowBudget) {
			$accountBalance = (int) ($rowBudget['finanz_budget'] ?? 0);
		}
		$rules = class_exists('FederationDataService')
			? FederationDataService::getFederationRulesByFederationId($db, $federationId)
			: array();
		$warn = (int) ($rules['ffp_warn_balance_eur'] ?? -5000000);
		$critical = (int) ($rules['ffp_critical_balance_eur'] ?? -15000000);
		$extreme = (int) ($rules['ffp_extreme_balance_eur'] ?? -30000000);
		$status = 'ok';
		$riskLevel = 0;
		if ($live['ffp_balance'] < $extreme || $accountBalance < -20000000) {
			$status = 'extreme';
			$riskLevel = 4;
		} elseif ($live['ffp_balance'] < $critical) {
			$status = 'critical';
			$riskLevel = 3;
		} elseif ($live['ffp_balance'] < $warn) {
			$status = 'warning';
			$riskLevel = 2;
		}

		$row['income_total'] = (int) ($live['income_total'] ?? 0);
		$row['expense_total'] = (int) ($live['expense_total'] ?? 0);
		$row['transfer_balance'] = (int) ($live['transfer_balance'] ?? 0);
		$row['account_balance'] = $accountBalance;
		$row['ffp_balance'] = (int) ($live['ffp_balance'] ?? 0);
		$row['status'] = $status;
		$row['risk_level'] = $riskLevel;
		$row['is_live'] = 1;
		return $row;
	}

	/**
	 * FFP snapshot from account movements when no row exists in federation_ffp_audit yet.
	 */
	private static function buildLiveFfpStatusWithoutAudit(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$ligaId = 0;
		try {
			$vr = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
			$vrow = $vr ? $vr->fetch_array() : null;
			if ($vr) {
				$vr->free();
			}
			$ligaId = (int) ($vrow['liga_id'] ?? 0);
		} catch (Exception $e) {
			$ligaId = 0;
		}

		$seasonId = 0;
		if ($ligaId > 0) {
			try {
				$sr = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\' ORDER BY id DESC', $ligaId, 1);
				$srow = $sr ? $sr->fetch_array() : null;
				if ($sr) {
					$sr->free();
				}
				if ($srow) {
					$seasonId = (int) ($srow['id'] ?? 0);
				}
			} catch (Exception $e) {
				$seasonId = 0;
			}
		}

		$range = self::resolveSeasonTimeWindow($db, $seasonId);
		$range['end'] = getNowAsTimestamp();
		$live = self::computeTeamFfp($db, $teamId, (int) $range['start'], (int) $range['end']);

		$accountBalance = 0;
		try {
			$rb = $db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
			$rowBudget = $rb ? $rb->fetch_array() : null;
			if ($rb) {
				$rb->free();
			}
			if ($rowBudget) {
				$accountBalance = (int) ($rowBudget['finanz_budget'] ?? 0);
			}
		} catch (Exception $e) {
			$accountBalance = 0;
		}

		$federationId = ($ligaId > 0) ? self::federationIdByLeague($db, $ligaId, false) : 0;
		$rules = class_exists('FederationDataService')
			? FederationDataService::getFederationRulesByFederationId($db, $federationId)
			: array();
		$warn = (int) ($rules['ffp_warn_balance_eur'] ?? -5000000);
		$critical = (int) ($rules['ffp_critical_balance_eur'] ?? -15000000);
		$extreme = (int) ($rules['ffp_extreme_balance_eur'] ?? -30000000);
		$status = 'ok';
		$riskLevel = 0;
		if ($live['ffp_balance'] < $extreme || $accountBalance < -20000000) {
			$status = 'extreme';
			$riskLevel = 4;
		} elseif ($live['ffp_balance'] < $critical) {
			$status = 'critical';
			$riskLevel = 3;
		} elseif ($live['ffp_balance'] < $warn) {
			$status = 'warning';
			$riskLevel = 2;
		}

		return array(
			'id' => 0,
			'season_id' => $seasonId,
			'league_id' => $ligaId,
			'federation_id' => $federationId,
			'team_id' => $teamId,
			'check_phase' => 'live_estimate',
			'income_total' => (int) ($live['income_total'] ?? 0),
			'expense_total' => (int) ($live['expense_total'] ?? 0),
			'transfer_balance' => (int) ($live['transfer_balance'] ?? 0),
			'account_balance' => $accountBalance,
			'ffp_balance' => (int) ($live['ffp_balance'] ?? 0),
			'status' => $status,
			'risk_level' => $riskLevel,
			'sanctions' => '',
			'created_at' => getNowAsTimestamp(),
			'is_live' => 1,
		);
	}

	private static function tableExists(DbConnection $db, $table) {
		$res = $db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string((string) $table) . "'");
		$ok = ($res && $res->num_rows > 0);
		if ($res) $res->free();
		return $ok;
	}
}

?>
