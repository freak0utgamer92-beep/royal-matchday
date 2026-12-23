<?php

/**
 * Central youth-transfer policy facade. Existing offer, loan, contract and
 * accounting services remain the executors.
 */
class YouthTransferPolicyService {
	public static function getSummary(WebSoccer $websoccer) {
		return array(
			'contract_offer_min_age' => YouthTransfersDataService::getYouthContractOfferMinAge($websoccer),
			'training_compensation_percent' => class_exists('YouthSolidarityDataService') ? YouthSolidarityDataService::SOLIDARITY_PERCENT : 0,
			'supports_loans' => class_exists('YouthAdvancedTransferDataService'),
			'supports_installments' => class_exists('YouthAdvancedTransferDataService'),
			'supports_contract_clauses' => class_exists('YouthAdvancedTransferDataService'),
		);
	}

	public static function assertInstantTransferAllowed(WebSoccer $websoccer, array $player) {
		if ((int) ($player['age'] ?? 0) >= YouthTransfersDataService::getYouthContractOfferMinAge($websoccer)) {
			throw new Exception(getMessage('youthteam_buy_err_use_offer'));
		}
	}

	public static function assertDirectOfferAllowed(WebSoccer $websoccer, array $player) {
		if ((int) ($player['age'] ?? 0) < YouthTransfersDataService::getYouthContractOfferMinAge($websoccer)) {
			throw new Exception(getMessage('youth_transferoffer_err_age'));
		}
	}

	public static function settleInstantTransfer(WebSoccer $websoccer, DbConnection $db, $buyerClubId, $sellerClubId, $amount, $buyerName, $sellerName) {
		$amount = max(0, (int) $amount);
		if ($amount < 1) {
			return;
		}
		BankAccountDataService::debitAmount($websoccer, $db, (int) $buyerClubId, $amount, 'youthteam_transferfee_subject', (string) $sellerName);
		BankAccountDataService::creditAmount($websoccer, $db, (int) $sellerClubId, $amount, 'youthteam_transferfee_subject', (string) $buyerName);
	}
}

?>
