<?php

/**
 * Erweiterte Jugend-Transfers: Leihe, Raten, Klauseln — analog AdvancedTransferDataService / Profi.
 */
class YouthAdvancedTransferDataService {
	private static $_schemaOk = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaOk) {
			return;
		}
		if (!self::_hasColumn($db, 'youthplayer', 'lending_owner_id')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `lending_owner_id` int(10) NOT NULL DEFAULT 0 AFTER `team_id`");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'youth_contract_state')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `youth_contract_state` mediumtext AFTER `marktwert`");
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_loan_contract` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
				`lender_team_id` int(10) NOT NULL,
				`borrower_team_id` int(10) NOT NULL,
				`start_ts` int(11) NOT NULL,
				`end_ts` int(11) NOT NULL,
				`loan_seasons` tinyint(3) NOT NULL DEFAULT 1,
				`loan_fee` int(10) NOT NULL DEFAULT 0,
				`salary_share_lender_pct` tinyint(3) NOT NULL DEFAULT 0,
				`min_play_pct` tinyint(3) NOT NULL DEFAULT 0,
				`match_count_total` smallint(5) NOT NULL DEFAULT 0,
				`match_count_played` smallint(5) NOT NULL DEFAULT 0,
				`fee_refund_processed` enum('1','0') NOT NULL DEFAULT '0',
				`buy_option_price` int(10) NOT NULL DEFAULT 0,
				`buy_option_installment_seasons` tinyint(3) NOT NULL DEFAULT 1,
				`buy_obligation` enum('1','0') NOT NULL DEFAULT '0',
				`buy_obligation_price` int(10) NOT NULL DEFAULT 0,
				`buy_obligation_installment_seasons` tinyint(3) NOT NULL DEFAULT 1,
				`status` varchar(16) NOT NULL DEFAULT 'active',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				`resolved_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `youth_loan_player` (`youthplayer_id`),
				KEY `youth_loan_status` (`status`,`end_ts`),
				CONSTRAINT `youth_loan_youth_fk` FOREIGN KEY (`youthplayer_id`) REFERENCES `youthplayer` (`id`) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_transfer_installment_plan` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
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
				KEY `youth_inst_active` (`status`,`buyer_club_id`),
				CONSTRAINT `youth_inst_youth_fk` FOREIGN KEY (`youthplayer_id`) REFERENCES `youthplayer` (`id`) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_transfer_player_clause` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
				`source_team_id` int(10) DEFAULT NULL,
				`clause_type` enum('release','resale','performance') NOT NULL,
				`value_amount` int(10) NOT NULL DEFAULT 0,
				`value_percent` tinyint(3) NOT NULL DEFAULT 0,
				`metric` varchar(16) DEFAULT NULL,
				`target_value` smallint(5) NOT NULL DEFAULT 0,
				`triggered` enum('1','0') NOT NULL DEFAULT '0',
				`status` varchar(16) NOT NULL DEFAULT 'active',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				`triggered_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `youth_clause_youth` (`youthplayer_id`),
				CONSTRAINT `youth_clause_youth_fk` FOREIGN KEY (`youthplayer_id`) REFERENCES `youthplayer` (`id`) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaOk = true;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}

	public static function applyYouthResaleBonusIfAny(WebSoccer $websoccer, DbConnection $db, $youthplayerId, $transferAmount, $sellerClubId) {
		self::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		$result = $db->querySelect('*', 'youth_transfer_player_clause',
			'youthplayer_id = %d AND clause_type = \'resale\' AND status = \'active\' AND triggered = \'0\' ORDER BY id ASC',
			$youthplayerId, 1);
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
					'transfer_resale_bonus_subject', getConfig('projectname'), 0, $youthplayerId);
			}
		}
		$db->queryUpdate(
			array('triggered' => '1', 'status' => 'triggered', 'triggered_ts' => (string) getNowAsTimestamp()),
			'youth_transfer_player_clause',
			'id = %d',
			$clause['id']
		);
	}

	public static function storeYouthClausesForNewContract(WebSoccer $websoccer, DbConnection $db, $youthplayerId, $sellerClubId, array $contractData) {
		self::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		$db->queryUpdate(array('status' => 'inactive'),
			'youth_transfer_player_clause',
			'youthplayer_id = %d AND status = \'active\'',
			$youthplayerId);

		$releaseClause = isset($contractData['release_clause']) ? (int) $contractData['release_clause'] : 0;
		$resalePct = isset($contractData['resale_bonus_pct']) ? (int) $contractData['resale_bonus_pct'] : 0;
		$perfMetric = isset($contractData['performance_metric']) ? trim((string) $contractData['performance_metric']) : '';
		$perfTarget = isset($contractData['performance_target']) ? (int) $contractData['performance_target'] : 0;
		$perfAmount = isset($contractData['performance_bonus_amount']) ? (int) $contractData['performance_bonus_amount'] : 0;

		if ($releaseClause > 0) {
			$db->queryInsert(array(
				'youthplayer_id' => (string) $youthplayerId,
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
			), 'youth_transfer_player_clause');
		}
		if ($resalePct > 0) {
			$db->queryInsert(array(
				'youthplayer_id' => (string) $youthplayerId,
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
			), 'youth_transfer_player_clause');
		}
		if ($perfAmount > 0 && strlen($perfMetric)) {
			$db->queryInsert(array(
				'youthplayer_id' => (string) $youthplayerId,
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
			), 'youth_transfer_player_clause');
		}
	}

	public static function createYouthLoanContract(WebSoccer $websoccer, DbConnection $db, $youthplayerId, $lenderTeamId, $borrowerTeamId, array $loanData) {
		self::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		$loanSeasons = max(1, min(2, (int) $loanData['loan_seasons']));
		$startTs = getNowAsTimestamp();
		$endTs = $startTs + $loanSeasons * 365 * 24 * 3600;
		$loanFee = max(0, (int) $loanData['loan_fee']);
		$salarySharePct = max(0, min(100, (int) (isset($loanData['loan_salary_share_pct']) ? $loanData['loan_salary_share_pct'] : 0)));
		$minPlayPct = max(0, min(100, (int) (isset($loanData['loan_min_play_pct']) ? $loanData['loan_min_play_pct'] : 0)));
		$buyOptionPrice = max(0, (int) $loanData['loan_buy_option_price']);
		$buyOptionInstallments = max(1, min(5, (int) (isset($loanData['loan_buy_option_installment_seasons']) ? $loanData['loan_buy_option_installment_seasons'] : 1)));
		$buyObligation = !empty($loanData['loan_buy_obligation']) ? '1' : '0';
		$buyObligationPrice = max(0, (int) $loanData['loan_buy_obligation_price']);
		$buyObligationInstallments = max(1, min(5, (int) (isset($loanData['loan_buy_obligation_installment_seasons']) ? $loanData['loan_buy_obligation_installment_seasons'] : 1)));

		$db->queryInsert(array(
			'youthplayer_id' => (string) $youthplayerId,
			'lender_team_id' => (string) $lenderTeamId,
			'borrower_team_id' => (string) $borrowerTeamId,
			'start_ts' => (string) $startTs,
			'end_ts' => (string) $endTs,
			'loan_seasons' => (string) $loanSeasons,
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
		), 'youth_loan_contract');

		if ($loanFee > 0) {
			$lenderTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $lenderTeamId);
			$borrowerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $borrowerTeamId);
			BankAccountDataService::debitAmount($websoccer, $db, $borrowerTeamId, $loanFee, 'transfer_loan_fee_subject',
				isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'), 0, $youthplayerId);
			BankAccountDataService::creditAmount($websoccer, $db, $lenderTeamId, $loanFee, 'transfer_loan_fee_subject',
				isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'), 0, $youthplayerId);
		}
	}

	public static function createYouthInstallmentPlan(WebSoccer $websoccer, DbConnection $db, $youthplayerId, $sellerClubId, $buyerClubId, $totalAmount, $seasonsTotal) {
		self::ensureSchema($db);
		$totalAmount = max(0, (int) $totalAmount);
		$seasonsTotal = max(1, min(5, (int) $seasonsTotal));
		if ($totalAmount < 1 || $seasonsTotal < 2) {
			return;
		}
		$amountPerSeason = (int) floor($totalAmount / $seasonsTotal);
		$residual = (int) ($totalAmount - ($amountPerSeason * $seasonsTotal));
		$db->queryInsert(array(
			'youthplayer_id' => (string) (int) $youthplayerId,
			'seller_club_id' => (string) (int) $sellerClubId,
			'buyer_club_id' => (string) (int) $buyerClubId,
			'total_amount' => (string) $totalAmount,
			'seasons_total' => (string) $seasonsTotal,
			'seasons_paid' => '0',
			'amount_per_season' => (string) $amountPerSeason,
			'residual_amount' => (string) $residual,
			'status' => 'active',
			'created_ts' => (string) getNowAsTimestamp(),
			'last_paid_ts' => '0',
		), 'youth_transfer_installment_plan');
	}

	/**
	 * Raten-Zahlungen pro Liga-Saisonwechsel (analog AdvancedTransferDataService::processInstallmentsForLeagueSeasonTurnover).
	 */
	public static function processYouthInstallmentsForLeagueSeasonTurnover(WebSoccer $websoccer, DbConnection $db, $leagueId, int $seasonId) {
		FinanceSeasonSettlementService::installments($websoccer, $db, (int) $leagueId, $seasonId, true);
	}

	/**
	 * Baut aus advanced_json ein Array im Stil von transfer_offer (Spaltennamen).
	 */
	public static function offerLikeFromAdvancedJson(array $adv) {
		$o = array(
			'loan_enabled' => isset($adv['loan_enabled']) ? $adv['loan_enabled'] : '0',
			'contract_matches' => isset($adv['contract_matches']) ? (int) $adv['contract_matches'] : (int) getConfig('transferoffers_contract_matches'),
			'contract_salary' => isset($adv['contract_salary']) ? (int) $adv['contract_salary'] : 0,
			'contract_goal_bonus' => isset($adv['contract_goal_bonus']) ? (int) $adv['contract_goal_bonus'] : 0,
			'contract_appearance_bonus' => isset($adv['contract_appearance_bonus']) ? (int) $adv['contract_appearance_bonus'] : 0,
			'contract_assist_bonus' => isset($adv['contract_assist_bonus']) ? (int) $adv['contract_assist_bonus'] : 0,
			'contract_title_bonus' => isset($adv['contract_title_bonus']) ? (int) $adv['contract_title_bonus'] : 0,
			'contract_clean_sheet_bonus' => isset($adv['contract_clean_sheet_bonus']) ? (int) $adv['contract_clean_sheet_bonus'] : 0,
			'contract_release_clause' => isset($adv['contract_release_clause']) ? (int) $adv['contract_release_clause'] : 0,
			'weiterverkauf_bonus_pct' => isset($adv['resale_bonus_pct']) ? (int) $adv['resale_bonus_pct'] : 0,
			'leistungsbonus_typ' => isset($adv['performance_metric']) ? $adv['performance_metric'] : '',
			'leistungsbonus_schwelle' => isset($adv['performance_target']) ? (int) $adv['performance_target'] : 0,
			'leistungsbonus_betrag' => isset($adv['performance_bonus_amount']) ? (int) $adv['performance_bonus_amount'] : 0,
			'loan_seasons' => isset($adv['loan_seasons']) ? (int) $adv['loan_seasons'] : 0,
			'loan_fee' => isset($adv['loan_fee']) ? (int) $adv['loan_fee'] : 0,
			'loan_salary_share_pct' => isset($adv['loan_salary_share_pct']) ? (int) $adv['loan_salary_share_pct'] : 0,
			'loan_min_play_pct' => isset($adv['loan_min_play_pct']) ? (int) $adv['loan_min_play_pct'] : 0,
			'loan_buy_option_price' => isset($adv['loan_buy_option_price']) ? (int) $adv['loan_buy_option_price'] : 0,
			'loan_buy_option_installment_seasons' => isset($adv['loan_buy_option_installment_seasons']) ? (int) $adv['loan_buy_option_installment_seasons'] : 1,
			'loan_buy_obligation' => isset($adv['loan_buy_obligation']) ? $adv['loan_buy_obligation'] : '0',
			'loan_buy_obligation_price' => isset($adv['loan_buy_obligation_price']) ? (int) $adv['loan_buy_obligation_price'] : 0,
			'loan_buy_obligation_installment_seasons' => isset($adv['loan_buy_obligation_installment_seasons']) ? (int) $adv['loan_buy_obligation_installment_seasons'] : 1,
			'installment_seasons' => isset($adv['installment_seasons']) ? max(1, min(5, (int) $adv['installment_seasons'])) : 1,
		);
		return $o;
	}
}
