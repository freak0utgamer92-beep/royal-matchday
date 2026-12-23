<?php

/**
 * Helper for AdvancedTransferSystem.
 */
class AdvancedTransferDataService {
	private static $_loanSchemaEnsured = false;
	private static $_installmentSchemaEnsured = false;
	private static $_transferInstallmentColumnsEnsured = false;
	private static $_transferYouthPromotionEnsured = false;
	private static $_transferLoanLogColumnsEnsured = false;

	private static function ensureLoanSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_loanSchemaEnsured) {
			return;
		}
		$columnsToAdd = array(
			"salary_share_lender_pct" => "ALTER TABLE `player_loan_contract` ADD COLUMN `salary_share_lender_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_fee`",
			"min_play_pct" => "ALTER TABLE `player_loan_contract` ADD COLUMN `min_play_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `salary_share_lender_pct`",
			"match_count_total" => "ALTER TABLE `player_loan_contract` ADD COLUMN `match_count_total` smallint(5) NOT NULL DEFAULT 0 AFTER `min_play_pct`",
			"match_count_played" => "ALTER TABLE `player_loan_contract` ADD COLUMN `match_count_played` smallint(5) NOT NULL DEFAULT 0 AFTER `match_count_total`",
			"fee_refund_processed" => "ALTER TABLE `player_loan_contract` ADD COLUMN `fee_refund_processed` enum('1','0') NOT NULL DEFAULT '0' AFTER `match_count_played`",
			"loan_seasons_remaining" => "ALTER TABLE `player_loan_contract` ADD COLUMN `loan_seasons_remaining` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_seasons`",
			"season_ack" => "ALTER TABLE `player_loan_contract` ADD COLUMN `season_ack` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_seasons_remaining`",
			"buy_option_installment_seasons" => "ALTER TABLE `player_loan_contract` ADD COLUMN `buy_option_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `buy_option_price`",
			"buy_obligation_installment_seasons" => "ALTER TABLE `player_loan_contract` ADD COLUMN `buy_obligation_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `buy_obligation_price`",
		);
		foreach ($columnsToAdd as $column => $alterSql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `player_loan_contract` LIKE '" . $column . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($alterSql);
			}
		}
		self::$_loanSchemaEnsured = true;
	}

	private static function ensureInstallmentSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_installmentSchemaEnsured) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `transfer_installment_plan` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`player_id` int(10) NOT NULL,
				`seller_club_id` int(10) NOT NULL,
				`buyer_club_id` int(10) NOT NULL,
				`total_amount` int(10) NOT NULL DEFAULT 0,
				`seasons_total` tinyint(3) NOT NULL DEFAULT 1,
				`seasons_paid` tinyint(3) NOT NULL DEFAULT 0,
				`amount_per_season` int(10) NOT NULL DEFAULT 0,
				`residual_amount` int(10) NOT NULL DEFAULT 0,
				`status` varchar(16) NOT NULL DEFAULT 'active',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				`last_paid_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `transfer_installment_active` (`status`,`buyer_club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_installmentSchemaEnsured = true;
	}

	private static function ensureTransferInstallmentColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_transferInstallmentColumnsEnsured) {
			return;
		}
		$columnsToAdd = array(
			'installment_seasons' => "ALTER TABLE `transfer` ADD COLUMN `installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `directtransfer_amount`",
			'installment_amount_per_season' => "ALTER TABLE `transfer` ADD COLUMN `installment_amount_per_season` int(10) NOT NULL DEFAULT 0 AFTER `installment_seasons`",
			'installment_residual_amount' => "ALTER TABLE `transfer` ADD COLUMN `installment_residual_amount` int(10) NOT NULL DEFAULT 0 AFTER `installment_amount_per_season`",
		);
		foreach ($columnsToAdd as $column => $alterSql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `transfer` LIKE '" . $column . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($alterSql);
			}
		}
		self::$_transferInstallmentColumnsEnsured = true;
	}

	private static function ensureTransferLoanLogColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_transferLoanLogColumnsEnsured) {
			return;
		}
		$columnsToAdd = array(
			'directtransfer_is_loan' => "ALTER TABLE `transfer` ADD COLUMN `directtransfer_is_loan` enum('0','1') NOT NULL DEFAULT '0' AFTER `directtransfer_player2`",
			'directtransfer_loan_fee' => "ALTER TABLE `transfer` ADD COLUMN `directtransfer_loan_fee` int(10) NOT NULL DEFAULT 0 AFTER `directtransfer_is_loan`",
			'directtransfer_loan_buy_option_price' => "ALTER TABLE `transfer` ADD COLUMN `directtransfer_loan_buy_option_price` int(10) NOT NULL DEFAULT 0 AFTER `directtransfer_loan_fee`",
			'directtransfer_loan_buy_obligation' => "ALTER TABLE `transfer` ADD COLUMN `directtransfer_loan_buy_obligation` enum('0','1') NOT NULL DEFAULT '0' AFTER `directtransfer_loan_buy_option_price`",
			'directtransfer_loan_buy_obligation_price' => "ALTER TABLE `transfer` ADD COLUMN `directtransfer_loan_buy_obligation_price` int(10) NOT NULL DEFAULT 0 AFTER `directtransfer_loan_buy_obligation`",
		);
		foreach ($columnsToAdd as $column => $alterSql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `transfer` LIKE '" . $column . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($alterSql);
			}
		}
		self::$_transferLoanLogColumnsEnsured = true;
	}

	public static function ensureTransferInstallmentLogSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::ensureTransferInstallmentColumns($db);
		self::ensureTransferYouthPromotionColumn($db);
		self::ensureTransferLoanLogColumns($db);
	}

	/**
	 * Executes loan workflow only when the bid/offer is explicitly a loan and economically consistent.
	 * Avoids bugs where loan_enabled was set but a full purchase fee was negotiated (no loan fee / option / obligation).
	 *
	 * @param array<string,mixed> $data Row like transfer_angebot or transfer_offer (loan_enabled, loan_fee, …).
	 * @param int $purchaseAmount Purchase fee (abloese / bid amount / offer_amount), without hand money.
	 * @param int $sellerClubId Selling club id (0 = no seller / edge cases).
	 */
	public static function bidShouldExecuteAsLoan(array $data, $purchaseAmount, $sellerClubId) {
		$loanRaw = isset($data['loan_enabled']) ? $data['loan_enabled'] : '0';
		$explicit = ($loanRaw === '1' || $loanRaw === 1 || $loanRaw === TRUE);
		if (!$explicit) {
			return FALSE;
		}
		$purchaseAmount = max(0, (int) $purchaseAmount);
		$sellerClubId = (int) $sellerClubId;
		$loanFee = isset($data['loan_fee']) ? (int) $data['loan_fee'] : 0;
		$buyOpt = isset($data['loan_buy_option_price']) ? (int) $data['loan_buy_option_price'] : 0;
		$buyOb = isset($data['loan_buy_obligation']) && (string) $data['loan_buy_obligation'] === '1';
		$buyObPrice = isset($data['loan_buy_obligation_price']) ? (int) $data['loan_buy_obligation_price'] : 0;
		if ($sellerClubId > 0 && $purchaseAmount > 0 && $loanFee === 0 && $buyOpt === 0 && !$buyOb && $buyObPrice === 0) {
			return FALSE;
		}
		return TRUE;
	}

	/**
	 * transfer.transfer_youth_promotion: 'to_first' | 'to_reserve' für Beförderung Jugend → Profi/Reserve (Ablöse 0).
	 */
	public static function ensureTransferYouthPromotionColumn(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_transferYouthPromotionEnsured) {
			return;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `transfer` LIKE 'transfer_youth_promotion'");
		$exists = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		if (!$exists) {
			@$db->connection->query(
				"ALTER TABLE `transfer` ADD COLUMN `transfer_youth_promotion` VARCHAR(16) NULL DEFAULT NULL AFTER `installment_residual_amount`"
			);
		}
		self::$_transferYouthPromotionEnsured = true;
	}

	public static function applyResaleBonusIfAny(WebSoccer $websoccer, DbConnection $db, $playerId, $transferAmount, $sellerClubId) {
		$result = $db->querySelect('*', 'transfer_player_clause',
			'player_id = %d AND clause_type = \'resale\' AND status = \'active\' AND triggered = \'0\' ORDER BY id ASC',
			$playerId, 1);
		$clause = $result->fetch_array();
		$result->free();
		if (!$clause) {
			return;
		}
		$sourceTeamId = isset($clause['source_team_id']) ? (int) $clause['source_team_id'] : 0;
		$pct = isset($clause['value_percent']) ? (int) $clause['value_percent'] : 0;
		if ($sourceTeamId > 0 && $pct > 0 && $sourceTeamId !== (int) $sellerClubId) {
			$bonus = (int) round(max(0, (int) $transferAmount) * $pct / 100);
			if ($bonus > 0) {
				BankAccountDataService::creditAmount($websoccer, $db, $sourceTeamId, $bonus,
					'transfer_resale_bonus_subject', getConfig('projectname'), (int) $playerId);
			}
		}
		$db->queryUpdate(
			array('triggered' => '1', 'status' => 'triggered', 'triggered_ts' => (string) getNowAsTimestamp()),
			'transfer_player_clause',
			'id = %d',
			$clause['id']
		);
	}

	/**
	 * Maps user input (DE/EN) to internal clause metric keys goals|assists|matches.
	 */
	public static function normalizePerformanceMetric($raw) {
		$s = strtolower(trim((string) $raw));
		if ($s === '') {
			return '';
		}
		if (in_array($s, array('goals', 'goal', 'tor', 'tore'), true)) {
			return 'goals';
		}
		if (in_array($s, array('assists', 'assist', 'vorlage', 'vorlagen'), true)) {
			return 'assists';
		}
		if (in_array($s, array('matches', 'match', 'spiele', 'spiel', 'einsätze', 'einsaetze'), true)) {
			return 'matches';
		}
		return '';
	}

	public static function storeClausesForNewContract(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, array $contractData) {
		// deactivate old non-triggered one-time clauses.
		$db->queryUpdate(array('status' => 'inactive'),
			'transfer_player_clause',
			'player_id = %d AND status = \'active\'',
			$playerId);

		$releaseClause = isset($contractData['release_clause']) ? (int) $contractData['release_clause'] : 0;
		$resalePct = isset($contractData['resale_bonus_pct']) ? (int) $contractData['resale_bonus_pct'] : 0;
		$perfMetric = isset($contractData['performance_metric']) ? self::normalizePerformanceMetric($contractData['performance_metric']) : '';
		$perfTarget = isset($contractData['performance_target']) ? (int) $contractData['performance_target'] : 0;
		$perfAmount = isset($contractData['performance_bonus_amount']) ? (int) $contractData['performance_bonus_amount'] : 0;

		if ($releaseClause > 0) {
			$db->queryInsert(array(
				'player_id' => (string) $playerId,
				'source_team_id' => (string) $sellerClubId,
				'clause_type' => 'release',
				'value_amount' => (string) $releaseClause,
				'value_percent' => '0',
				'metric' => '',
				'target_value' => '0',
				'triggered' => '0',
				'status' => 'active',
				'created_ts' => (string) getNowAsTimestamp(),
				'triggered_ts' => '0',
			), 'transfer_player_clause');
		}
		if ($resalePct > 0) {
			$db->queryInsert(array(
				'player_id' => (string) $playerId,
				'source_team_id' => (string) $sellerClubId,
				'clause_type' => 'resale',
				'value_amount' => '0',
				'value_percent' => (string) max(0, min(100, $resalePct)),
				'metric' => '',
				'target_value' => '0',
				'triggered' => '0',
				'status' => 'active',
				'created_ts' => (string) getNowAsTimestamp(),
				'triggered_ts' => '0',
			), 'transfer_player_clause');
		}
		if ($perfAmount > 0 && $perfTarget > 0 && in_array($perfMetric, array('goals', 'assists', 'matches'), true)) {
			$db->queryInsert(array(
				'player_id' => (string) $playerId,
				'source_team_id' => (string) $sellerClubId,
				'clause_type' => 'performance',
				'value_amount' => (string) $perfAmount,
				'value_percent' => '0',
				'metric' => $perfMetric,
				'target_value' => (string) $perfTarget,
				'triggered' => '0',
				'status' => 'active',
				'created_ts' => (string) getNowAsTimestamp(),
				'triggered_ts' => '0',
			), 'transfer_player_clause');
		}
	}

	public static function createLoanContract(WebSoccer $websoccer, DbConnection $db, $playerId, $lenderTeamId, $borrowerTeamId, array $loanData, $insideTransaction = false) {
		self::ensureLoanSchema($db);
		$loanSeasons = max(1, min(2, (int) $loanData['loan_seasons']));
		$startTs = getNowAsTimestamp();
		// The end is tied to completed league seasons, not to elapsed calendar days.
		$endTs = 0;
		$loanFee = max(0, (int) $loanData['loan_fee']);
		$salarySharePct = max(0, min(100, (int) (isset($loanData['loan_salary_share_pct']) ? $loanData['loan_salary_share_pct'] : 0)));
		$minPlayPct = max(0, min(100, (int) (isset($loanData['loan_min_play_pct']) ? $loanData['loan_min_play_pct'] : 0)));
		$buyOptionPrice = max(0, (int) $loanData['loan_buy_option_price']);
		$buyOptionInstallments = max(1, min(5, (int) (isset($loanData['loan_buy_option_installment_seasons']) ? $loanData['loan_buy_option_installment_seasons'] : 1)));
		$buyObligation = !empty($loanData['loan_buy_obligation']) ? '1' : '0';
		$buyObligationPrice = max(0, (int) $loanData['loan_buy_obligation_price']);
		$buyObligationInstallments = max(1, min(5, (int) (isset($loanData['loan_buy_obligation_installment_seasons']) ? $loanData['loan_buy_obligation_installment_seasons'] : 1)));

		$loanColumns = array(
			'player_id' => (string) $playerId,
			'lender_team_id' => (string) $lenderTeamId,
			'borrower_team_id' => (string) $borrowerTeamId,
			'start_ts' => (string) $startTs,
			'end_ts' => (string) $endTs,
			'loan_seasons' => (string) $loanSeasons,
			'loan_seasons_remaining' => (string) $loanSeasons,
			'season_ack' => '0',
			'loan_fee' => (string) $loanFee,
			'salary_share_lender_pct' => (string) $salarySharePct,
			'min_play_pct' => (string) $minPlayPct,
			'match_count_total' => '0',
			'match_count_played' => '0',
			'fee_refund_processed' => '0',
			'buy_option_price' => (string) $buyOptionPrice,
			'buy_option_installment_seasons' => (string) $buyOptionInstallments,
			'buy_obligation' => $buyObligation,
			'buy_obligation_price' => (string) $buyObligationPrice,
			'buy_obligation_installment_seasons' => (string) $buyObligationInstallments,
			'status' => 'active',
			'created_ts' => (string) $startTs,
			'resolved_ts' => '0',
		);
		if ($buyObligation === '1' && !empty($loanData['purchase_contract'])) {
			$loanColumns['purchase_contract_json'] = json_encode($loanData['purchase_contract'], JSON_THROW_ON_ERROR);
		}
		$db->queryInsert($loanColumns, 'player_loan_contract');

		if ($loanFee > 0) {
			$lenderTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $lenderTeamId);
			$borrowerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $borrowerTeamId);
			BankAccountDataService::debitAmount($websoccer, $db, $borrowerTeamId, $loanFee, 'transfer_loan_fee_subject',
				isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'), (int) $playerId, 0, $insideTransaction);
			BankAccountDataService::creditAmount($websoccer, $db, $lenderTeamId, $loanFee, 'transfer_loan_fee_subject',
				isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'), (int) $playerId, 0, $insideTransaction);
		}
	}

	public static function applyLoanPurchaseContract(WebSoccer $website, DbConnection $db, array $loan): void {
		$snapshot = $loan['purchase_contract_json'] ?? '';
		if ($snapshot === '') { return; }
		$contract = json_decode($snapshot, true, 16, JSON_THROW_ON_ERROR);
		$player = (int) $loan['player_id'];
		$columns = [
			'vertrag_spiele'=>'contract_matches','vertrag_gehalt'=>'contract_salary','vertrag_torpraemie'=>'contract_goal_bonus',
			'vertrag_einsatzpraemie'=>'contract_appearance_bonus','vertrag_vorlagenpraemie'=>'contract_assist_bonus',
			'vertrag_titelpraemie'=>'contract_title_bonus','vertrag_zu_null_praemie'=>'contract_clean_sheet_bonus',
			'vertrag_ausstiegsklausel'=>'contract_release_clause',
		];
		$terms = [];
		foreach ($columns as $column => $key) {
			$terms[$column] = (string) max(0, (int) ($contract[$key] ?? 0));
		}
		$db->queryUpdate($terms, 'spieler', 'id = %d', $player);
		self::storeClausesForNewContract($website, $db, $player, (int) $loan['lender_team_id'], [
			'release_clause'=>$contract['contract_release_clause'] ?? 0,
			'resale_bonus_pct'=>$contract['weiterverkauf_bonus_pct'] ?? 0,
			'performance_metric'=>$contract['leistungsbonus_typ'] ?? '',
			'performance_target'=>$contract['leistungsbonus_schwelle'] ?? 0,
			'performance_bonus_amount'=>$contract['leistungsbonus_betrag'] ?? 0,
		]);
	}

	/** Marks a loan due once lender and borrower have each completed a league season. */
    public static function prepareSeasonLoanSchema(DbConnection $db): void {
        self::ensureLoanSchema($db);
    }

	public static function processSeasonEndLoanContracts(WebSoccer $websoccer, DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return;
		self::ensureLoanSchema($db);
		$rows = $db->querySelect(
			'L.*, B.liga_id AS borrower_liga, O.liga_id AS lender_liga',
			'player_loan_contract AS L INNER JOIN verein AS B ON B.id = L.borrower_team_id INNER JOIN verein AS O ON O.id = L.lender_team_id',
			"L.status = 'active'"
		);
		while ($loan = $rows->fetch_array()) {
			$ack = (int) $loan['season_ack'];
			$borrowerLeague = (int) $loan['borrower_liga'];
			$lenderLeague = (int) $loan['lender_liga'];
			if ($borrowerLeague < 1 && $lenderLeague > 0) $ack |= 1;
			if ($lenderLeague < 1 && $borrowerLeague > 0) $ack |= 2;
			if ($borrowerLeague === $leagueId) $ack |= 1;
			if ($lenderLeague === $leagueId) $ack |= 2;
			if ($ack < 3) {
				$db->queryUpdate(array('season_ack' => (string) $ack), 'player_loan_contract', 'id = %d', (int) $loan['id']);
				continue;
			}
			$remaining = max(0, (int) $loan['loan_seasons_remaining'] - 1);
			if ($remaining > 0) {
				$db->queryUpdate(array('loan_seasons_remaining' => (string) $remaining, 'season_ack' => '0'), 'player_loan_contract', 'id = %d', (int) $loan['id']);
				$db->queryUpdate(array('lending_matches' => (string) $remaining, 'lending_season_ack' => '0'), 'spieler', 'id = %d', (int) $loan['player_id']);
			} else {
				// The monitoring job applies return, purchase option, or purchase obligation atomically.
				$db->queryUpdate(array('loan_seasons_remaining' => '0', 'season_ack' => '3', 'end_ts' => (string) getNowAsTimestamp()), 'player_loan_contract', 'id = %d', (int) $loan['id']);
			}
		}
		$rows->free();
	}

	public static function prepareInstallmentSchema(DbConnection $db) {
		self::ensureInstallmentSchema($db);
	}

	public static function firstInstallmentAmount($totalAmount, $seasonsTotal) {
		$total = max(0, (int) $totalAmount);
		$seasons = max(1, min(5, (int) $seasonsTotal));
		return $total - intdiv($total, $seasons) * ($seasons - 1);
	}

	public static function createInstallmentPlan(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, $buyerClubId, $totalAmount, $seasonsTotal, $insideTransaction = false) {
		self::ensureInstallmentSchema($db);
		$totalAmount = max(0, (int) $totalAmount);
		$seasonsTotal = max(1, min(5, (int) $seasonsTotal));
		if ($totalAmount < 1 || $seasonsTotal < 2) {
			return;
		}
		$amountPerSeason = (int) floor($totalAmount / $seasonsTotal);
		$residual = (int) ($totalAmount - ($amountPerSeason * $seasonsTotal));
		// The first instalment is due when the transfer is completed. Previously
		// the plan was only stored and both clubs kept their old balance until the
		// season job ran, although the offer dialog reserved this exact amount.
		$firstAmount = self::firstInstallmentAmount($totalAmount, $seasonsTotal);
		if ($firstAmount > 0) {
			$playerName = class_exists('TransferCompletionService')
				? TransferCompletionService::playerDisplayName($websoccer, $db, (int) $playerId) : ('Spieler #' . (int) $playerId);
			BankAccountDataService::debitAmount($websoccer, $db, (int) $buyerClubId, $firstAmount,
				'directtransfer_subject', $playerName, 0, 0, $insideTransaction);
			BankAccountDataService::creditAmount($websoccer, $db, (int) $sellerClubId, $firstAmount,
				'directtransfer_subject', $playerName, 0, 0, $insideTransaction);
		}
		$db->queryInsert(array(
			'player_id' => (string) $playerId,
			'seller_club_id' => (string) $sellerClubId,
			'buyer_club_id' => (string) $buyerClubId,
			'total_amount' => (string) $totalAmount,
			'seasons_total' => (string) $seasonsTotal,
			'seasons_paid' => '1',
			'amount_per_season' => (string) $amountPerSeason,
			'residual_amount' => (string) $residual,
			'residual_paid_upfront' => '1',
			'status' => 'active',
			'created_ts' => (string) getNowAsTimestamp(),
			'last_paid_ts' => (string) getNowAsTimestamp(),
		), 'transfer_installment_plan');
	}

	/**
	 * Writes a permanent transfer row when a loan is converted to a full purchase (Kaufoption gezogen oder Kaufpflicht).
	 * Loan-only rows (directtransfer_is_loan=1) stay out of the player "Transfers" tab; this row is what appears there.
	 */
	public static function logPermanentTransferAfterLoanPurchase(WebSoccer $websoccer, DbConnection $db,
			$playerId, $lenderTeamId, $borrowerTeamId, $amount, $installmentSeasons = 1, $youthSolidarityAmount = 0) {
		self::ensureTransferInstallmentLogSchema($db);
		$amount = max(0, (int) $amount);
		if ($amount < 1) {
			return;
		}
		$installmentSeasons = max(1, min(5, (int) $installmentSeasons));
		$installmentAmountPerSeason = 0;
		$installmentResidual = 0;
		if ($installmentSeasons > 1) {
			$installmentAmountPerSeason = (int) floor($amount / $installmentSeasons);
			$installmentResidual = (int) ($amount - ($installmentAmountPerSeason * $installmentSeasons));
		}
		$sellerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $lenderTeamId);
		$buyerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $borrowerTeamId);
		$sellerUserId = isset($sellerTeam['user_id']) ? (int) $sellerTeam['user_id'] : 0;
		$buyerUserId = isset($buyerTeam['user_id']) ? (int) $buyerTeam['user_id'] : 0;
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'bid_id' => 0,
			'datum' => $now,
			'spieler_id' => (int) $playerId,
			'seller_user_id' => $sellerUserId,
			'seller_club_id' => (int) $lenderTeamId,
			'buyer_user_id' => $buyerUserId,
			'buyer_club_id' => (int) $borrowerTeamId,
			'directtransfer_amount' => $amount,
			'installment_seasons' => $installmentSeasons,
			'installment_amount_per_season' => $installmentAmountPerSeason,
			'installment_residual_amount' => $installmentResidual,
			'directtransfer_player1' => 0,
			'directtransfer_player2' => 0,
			'directtransfer_is_loan' => '0',
			'directtransfer_loan_fee' => 0,
			'directtransfer_loan_buy_option_price' => 0,
			'directtransfer_loan_buy_obligation' => '0',
			'directtransfer_loan_buy_obligation_price' => 0,
			'transfer_youth_solidarity_amount' => (int) $youthSolidarityAmount,
		), 'transfer');
		$transferId = (int) $db->getLastInsertedId();
		$playerName = TransferCompletionService::playerDisplayName($websoccer, $db, (int) $playerId);
		return array(
			'transfer_id' => $transferId,
			'player_id' => (int) $playerId,
			'player_name' => $playerName,
			'seller_user_id' => $sellerUserId,
			'seller_club_id' => (int) $lenderTeamId,
			'buyer_user_id' => $buyerUserId,
			'buyer_club_id' => (int) $borrowerTeamId,
			'amount' => $amount,
			'is_loan' => false,
			'source' => 'loan_purchase',
			'seller_team_name' => (string) (isset($sellerTeam['team_name']) ? $sellerTeam['team_name'] : ''),
			'buyer_team_name' => (string) (isset($buyerTeam['team_name']) ? $buyerTeam['team_name'] : ''),
			'publish_news' => true,
			'award_users' => true,
			'mark_social_accepted' => false,
			'publish_external_forum' => true,
			'run_veteran_join' => false,
			'installment_seasons' => $installmentSeasons
		);
	}

	public static function getInstallmentPlanByTransferData(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, $buyerClubId, $totalAmount, $maxAgeSeconds = 300) {
		self::ensureInstallmentSchema($db);
		$minCreated = getNowAsTimestamp() - max(30, (int) $maxAgeSeconds);
		$result = $db->querySelect('*', 'transfer_installment_plan',
			'player_id = %d AND seller_club_id = %d AND buyer_club_id = %d AND total_amount = %d AND created_ts >= %d ORDER BY id DESC',
			array((int) $playerId, (int) $sellerClubId, (int) $buyerClubId, (int) $totalAmount, (int) $minCreated), 1);
		$row = $result->fetch_array();
		$result->free();
		return $row;
	}

	public static function getActiveInstallmentPlansOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureInstallmentSchema($db);
		$result = $db->querySelect(
			array(
				'IP.id' => 'id',
				'IP.player_id' => 'player_id',
				'P.vorname' => 'player_firstname',
				'P.nachname' => 'player_lastname',
				'P.kunstname' => 'player_pseudonym',
				'IP.total_amount' => 'total_amount',
				'IP.seasons_total' => 'seasons_total',
				'IP.seasons_paid' => 'seasons_paid',
				'IP.amount_per_season' => 'amount_per_season',
				'IP.residual_amount' => 'residual_amount',
				'IP.buyer_club_id' => 'buyer_club_id',
				'IP.seller_club_id' => 'seller_club_id',
				'BUYER.name' => 'buyer_name',
				'SELLER.name' => 'seller_name',
			),
			'transfer_installment_plan AS IP'
			. ' LEFT JOIN spieler AS P ON P.id = IP.player_id'
			. ' INNER JOIN verein AS BUYER ON BUYER.id = IP.buyer_club_id'
			. ' INNER JOIN verein AS SELLER ON SELLER.id = IP.seller_club_id',
			"IP.status = 'active' AND (IP.buyer_club_id = %d OR IP.seller_club_id = %d) ORDER BY IP.created_ts DESC",
			array((int) $teamId, (int) $teamId)
		);
		$plans = array();
		while ($row = $result->fetch_array()) {
			$plans[] = $row;
		}
		$result->free();
		return $plans;
	}

	public static function getInstallmentProgressForTransfer(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, $buyerClubId, $totalAmount, $fromTs = 0) {
		self::ensureInstallmentSchema($db);
		$result = $db->querySelect('*', 'transfer_installment_plan',
			'player_id = %d AND seller_club_id = %d AND buyer_club_id = %d AND total_amount = %d AND created_ts >= %d ORDER BY id DESC',
			array((int) $playerId, (int) $sellerClubId, (int) $buyerClubId, (int) $totalAmount, (int) $fromTs), 1);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) {
			return null;
		}
		$total = max(1, (int) $row['seasons_total']);
		$paid = max(0, min($total, (int) $row['seasons_paid']));
		return array(
			'total' => $total,
			'paid' => $paid,
			'open' => max(0, $total - $paid)
		);
	}

	public static function processInstallmentsForLeagueSeasonTurnover(WebSoccer $websoccer, DbConnection $db, $leagueId, int $seasonId) {
		FinanceSeasonSettlementService::installments($websoccer, $db, (int) $leagueId, $seasonId, false);
	}

	/**
	 * Sets all matching open transfer clauses for a player to inactive (removes them from the finances Klauseln tab).
	 *
	 * @param int $playerId Pro player id or youth player id when $isYouth is true
	 * @param string $direction incoming|outgoing (same semantics as FinancesModel::getClauseOverview)
	 * @return int number of clause rows updated
	 */
	public static function dismissActiveClausesForPlayerInFinanceOverview(WebSoccer $websoccer, DbConnection $db,
			$playerId, $isYouth, array $clubIds, $direction) {
		$direction = strtolower(trim((string) $direction));
		if (!in_array($direction, array('incoming', 'outgoing'), true)) {
			return 0;
		}
		$clubSql = implode(',', array_map('intval', $clubIds));
		if ($clubSql === '') {
			return 0;
		}
		if ($isYouth) {
			return self::_dismissYouthFinanceClauses($db, (int) $playerId, $clubSql, $direction);
		}
		return self::_dismissProFinanceClauses($db, (int) $playerId, $clubSql, $direction);
	}

	private static function _dismissProFinanceClauses(DbConnection $db, $pid, $clubSql, $direction) {
		if ($pid < 1) {
			return 0;
		}
		$ids = array();
		if ($direction === 'incoming') {
			$where = 'player_id = %d AND status = \'active\' AND triggered = \'0\' AND source_team_id IN (' . $clubSql . ')';
			$res = $db->querySelect('id', 'transfer_player_clause', $where, array($pid), 0);
		} else {
			$columns = array('C.id' => 'id');
			$from = 'transfer_player_clause AS C INNER JOIN spieler AS P ON P.id = C.player_id';
			$where = 'C.player_id = %d AND C.status = \'active\' AND C.triggered = \'0\' AND C.source_team_id IS NOT NULL'
				. ' AND C.source_team_id NOT IN (' . $clubSql . ') AND P.verein_id IN (' . $clubSql . ')';
			$res = $db->querySelect($columns, $from, $where, array($pid), 0);
		}
		while ($row = $res->fetch_array()) {
			$ids[] = (int) $row['id'];
		}
		$res->free();
		return self::_setClauseRowsInactiveByIds($db, 'transfer_player_clause', $ids);
	}

	private static function _dismissYouthFinanceClauses(DbConnection $db, $yid, $clubSql, $direction) {
		if (!class_exists('YouthAdvancedTransferDataService')) {
			return 0;
		}
		YouthAdvancedTransferDataService::ensureSchema($db);
		if ($yid < 1) {
			return 0;
		}
		$ids = array();
		if ($direction === 'incoming') {
			$where = 'youthplayer_id = %d AND status = \'active\' AND triggered = \'0\' AND source_team_id IN (' . $clubSql . ')';
			$res = $db->querySelect('id', 'youth_transfer_player_clause', $where, array($yid), 0);
		} else {
			$columns = array('C.id' => 'id');
			$from = 'youth_transfer_player_clause AS C INNER JOIN youthplayer AS Y ON Y.id = C.youthplayer_id';
			$where = 'C.youthplayer_id = %d AND C.status = \'active\' AND C.triggered = \'0\' AND C.source_team_id IS NOT NULL'
				. ' AND C.source_team_id NOT IN (' . $clubSql . ') AND Y.team_id IN (' . $clubSql . ')';
			$res = $db->querySelect($columns, $from, $where, array($yid), 0);
		}
		while ($row = $res->fetch_array()) {
			$ids[] = (int) $row['id'];
		}
		$res->free();
		return self::_setClauseRowsInactiveByIds($db, 'youth_transfer_player_clause', $ids);
	}

	private static function _setClauseRowsInactiveByIds(DbConnection $db, $table, array $ids) {
		$n = 0;
		foreach ($ids as $id) {
			if ($id < 1) {
				continue;
			}
			$db->queryUpdate(array('status' => 'inactive'), $table, 'id = %d', $id);
			$n++;
		}
		return $n;
	}
}

?>
