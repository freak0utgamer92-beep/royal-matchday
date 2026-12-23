<?php

/**
 * Extended finance categories, cashflow and period calculation.
 *
 * MVP:
 * - extends `konto` table (schema-on-demand)
 * - maps known subject keys to finance category codes
 * - provides aggregated sums for UI reports
 */
class FinanceCategoriesDataService {

	private static function _hasColumn(DbConnection $db, $table, $column) {
		if (!$db || !(string) $table || !(string) $column) {
			return false;
		}
		$table = (string) $table;
		$column = (string) $column;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) return false;
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		if (!self::_hasColumn($db, 'konto', 'id')) {
			return;
		}

		$add = function ($column, $ddl) use ($db) {
			if (!self::_hasColumn($db, 'konto', $column)) {
				@$db->connection->query("ALTER TABLE `konto` ADD COLUMN `" . $column . "` " . $ddl);
			}
		};

		$add('finance_category', "VARCHAR(80) NOT NULL DEFAULT 'uncategorized'");
		$add('finance_type', "VARCHAR(10) NOT NULL DEFAULT 'other'"); // income/expense/other
		$add('finance_period_year', "SMALLINT(6) NOT NULL DEFAULT 0");
		$add('finance_period_month', "TINYINT(3) NOT NULL DEFAULT 0");
		$add('reference_player_id', "INT(10) NOT NULL DEFAULT 0");
		$add('reference_youthplayer_id', "INT(10) NOT NULL DEFAULT 0");
	}

	/**
	 * @param int $playerId
	 */
	public static function assignKontoPlayerReferenceIfSupported(DbConnection $db, array &$columns, $playerId) {
		if ((int) $playerId < 1) {
			return;
		}
		self::ensureSchema($db);
		if (self::_hasColumn($db, 'konto', 'reference_player_id')) {
			$columns['reference_player_id'] = (string) (int) $playerId;
		}
	}

	/**
	 * @param int $youthplayerId
	 */
	public static function assignKontoYouthReferenceIfSupported(DbConnection $db, array &$columns, $youthplayerId) {
		if ((int) $youthplayerId < 1) {
			return;
		}
		self::ensureSchema($db);
		if (self::_hasColumn($db, 'konto', 'reference_youthplayer_id')) {
			$columns['reference_youthplayer_id'] = (string) (int) $youthplayerId;
		}
	}

	public static function kontoHasReferencePlayerColumn(DbConnection $db) {
		self::ensureSchema($db);
		return self::_hasColumn($db, 'konto', 'reference_player_id');
	}

	public static function kontoHasReferenceYouthplayerColumn(DbConnection $db) {
		self::ensureSchema($db);
		return self::_hasColumn($db, 'konto', 'reference_youthplayer_id');
	}

	/**
	 * Maps the subject string (usually message key) to a stable category code.
	 * Note: we intentionally do this without i18n, because `BankAccountDataService`
	 * may be called from places without I18n context.
	 */
	public static function mapSubjectToCategory($subject, $amount) {
		$s = (string) $subject;
		// Normalize some common formats.
		$sNorm = strtolower($s);

		// Income
		if (str_contains($sNorm, 'credit_take_subject')) return 'bank_disbursement';
		if (str_contains($sNorm, 'credit_repay_subject') || str_contains($sNorm, 'credit_installment_subject')) return 'bank_repayment';
		if (str_contains($sNorm, 'sponsor_base_season_subject')) return 'sponsor_base';
        if (str_starts_with($sNorm,'seasontickets_')) return 'ticket_sales';
		if (strpos($sNorm, 'match_ticketrevenue_subject') !== false || strpos($sNorm, 'ticketverk') !== false) {
			return 'ticket_sales';
		}
		if (strpos($sNorm, 'match_sponsorpayment_subject') !== false || strpos($sNorm, 'sponsorenprmie') !== false) {
			return 'sponsor_premium';
		}
		if (strpos($sNorm,'fanaktion')===0) {
			return 'stadium_environment_costs';
		}
		if (strpos($sNorm, 'fanshop_revenue_subject') !== false || (strpos($sNorm, 'fanshop') !== false && $amount > 0)) {
			return 'merchandising';
		}
		if ($amount < 0 && (str_starts_with($sNorm,'fanshop_') || strpos($sNorm,'fanshop: production') !== false)) {
			return 'merchandising_costs';
		}
		if (strpos($sNorm, 'directtransfer_subject') !== false) {
			return ($amount > 0) ? 'transfer_income' : 'transfer_expense';
		}
		if (strpos($sNorm, 'transfer_resale_bonus_subject') !== false) {
			return 'transfer_income';
		}
		if (strpos($sNorm, 'transfer_youth_solidarity_subject') !== false) {
			return ($amount > 0) ? 'youth_solidarity_income' : 'youth_solidarity_expense';
		}
		if (strpos($sNorm, 'cup_cuproundaward') !== false) {
			return 'cup_awards';
		}
		if (strpos($sNorm, 'cup_') !== false && $amount > 0) {
			return 'cup_awards';
		}
		if (strpos($sNorm, 'sponsor_championship_bonus_subject') !== false) {
			return 'sponsor_championship_bonus';
		}
		if (strpos($sNorm, 'seasontarget_accomplished_reward_subject') !== false) {
			return 'season_target_reward';
		}
		if (strpos($sNorm, 'season_reserve_reward_subject') !== false) {
			return 'season_reserve_reward';
		}
		if (strpos($sNorm, 'stadiumenvironment_matchincome_subject') !== false) {
			return 'stadium_environment_income';
		}
		if (strpos($sNorm, 'stadium_modular_loan_disbursement_subject') !== false) {
			return 'stadium_loan_disbursement';
		}
		if (strpos($sNorm, 'lending_fee_subject') !== false) {
			return ($amount > 0) ? 'lending_income' : 'lending_fee_expense';
		}
		if (strpos($sNorm, 'youthteam_transferfee_subject') !== false) {
			return ($amount > 0) ? 'youth_transfer_income' : 'youth_transfer_expense';
		}
		if (strpos($sNorm, 'transfer_transaction_subject_fee') !== false) {
			return ($amount > 0) ? 'transfer_income' : 'transfer_expense';
		}
		if (strpos($sNorm, 'transfer_installment_subject') !== false) {
			return ($amount > 0) ? 'transfer_income' : 'transfer_installments';
		}
		if (strpos($sNorm, 'transfer_loan_fee_subject') !== false || strpos($sNorm, 'transfer_loan_salary_share_subject') !== false || strpos($sNorm, 'transfer_loan_minplay_penalty_subject') !== false) {
			return ($amount > 0) ? 'loan_income' : 'loan_expense';
		}
		if (strpos($sNorm, 'player_auction_seller_fee') !== false) {
			return 'player_auction_income';
		}
		if (strpos($sNorm, 'player_auction_escrow_refund') !== false) {
			return 'player_auction_income';
		}
		if (strpos($sNorm, 'stockmarket_ipo_sale_subject') !== false) {
			return 'stockmarket_ipo_income';
		}
		if (strpos($sNorm, 'stockmarket_admin_injection_subject') !== false) {
			return 'stockmarket_admin_injection';
		}
		if (strpos($sNorm, 'fine_refund_subject') !== false) {
			return 'sanction_refund';
		}
		if (strpos($sNorm, 'license_fee_refund_subject') !== false) {
			return 'license_fee_refund';
		}

		// Expenses
		if (strpos($sNorm, 'match_salarypayment_subject') !== false || strpos($sNorm, 'youthteam_salarypayment_subject') !== false || strpos($sNorm, 'staff_weekly_salary_subject') !== false) {
			return 'wages';
		}
		if (strpos($sNorm, 'match_bonuspayment_subject') !== false) {
			return 'bonuses';
		}
		if (strpos($sNorm, 'language_course_weekly_fee_subject') !== false) {
			return 'language_courses';
		}
		if (strpos($sNorm, 'youthcamp_build_cost_subject') !== false) {
			return 'youth_camp_setup';
		}
		if (strpos($sNorm, 'youthcamp_daily_cost_subject') !== false) {
			return 'youth_camp_maintenance';
		}
		if (strpos($sNorm, 'staff_dismiss_compensation_subject') !== false) {
			return 'staff_dismissal';
		}
		if (strpos($sNorm, 'transfer_transaction_subject_handmoney') !== false) {
			return 'transfer_handmoney';
		}
		if (strpos($sNorm, 'transfer_loan_minplay_penalty_subject') !== false) {
			return 'loan_minplay_penalty';
		}
		if (strpos($sNorm, 'transfer_loan_payment') !== false) {
			return 'loan_payments';
		}
		if (strpos($sNorm, 'lending_fee_subject') !== false && $amount < 0) {
			return 'lending_fee_expense';
		}
		if (strpos($sNorm, 'youthteam_transferfee_subject') !== false && $amount < 0) {
			return 'youth_transfer_expense';
		}
		// (negative installment amounts are handled above)
		if (strpos($sNorm, 'player_auction_escrow_debit') !== false) {
			return 'player_auction_escrow_debit';
		}
		if (strpos($sNorm, 'player_auction_escrow_refund') !== false) {
			return 'player_auction_income';
		}
		if (strpos($sNorm, 'stadiumenvironment_costs_per_match_subject') !== false || strpos($sNorm, 'campus_v3_upkeep_subject') !== false || strpos($sNorm, 'campus_v3_maintenance_subject') !== false) {
			return 'stadium_environment_costs';
		}
		if (strpos($sNorm, 'stadium_modular_loan_payment_subject') !== false || strpos($sNorm, 'stadium_modular_loan_early_subject') !== false) {
			return 'stadium_loan_payment';
		}
		if (strpos($sNorm, 'seasontarget_failed_penalty_subject') !== false) {
			return 'season_target_penalty';
		}
		if (strpos($sNorm, 'stadium_modular_loan_payment') !== false) {
			return 'stadium_loan_payment';
		}
		if (strpos($sNorm, 'emissionsgeb') !== false || strpos($sNorm,'rückkaufgeb') !== false) {
            return 'stockmarket_fee_expense';
        }
		if (strpos($sNorm, 'stockmarket_buyback_subject') !== false) {
			return 'stockmarket_buyback_expense';
		}
		if (strpos($sNorm, 'stockmarket_dividend_subject') !== false) {
			return 'stockmarket_dividend_expense';
		}
		if (strpos($sNorm, 'tax_annual_subject') !== false) {
			return 'license_fee';
		}
		if (strpos($sNorm, 'fine_subject') !== false) {
			return 'sanction_fine';
		}

		// Fallback by amount direction.
		return ($amount > 0) ? 'income_other' : 'expense_other';
	}

	public static function getYearMonthFromTimestamp($ts) {
		$ts = (int) $ts;
		$y = (int) date('Y', $ts);
		$m = (int) date('n', $ts); // 1..12
		return array($y, $m);
	}
}

?>
