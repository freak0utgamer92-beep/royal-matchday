<?php
/**
 * Phase 2: Leihangebote, Spielertausch — nutzt dasselbe transfer_offer / transfer_angebot wie User.
 */
class AiTransferOfferBuilderService {

	/**
	 * @param array<string,mixed> $profile
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $buyerTeam
	 * @return array<string,mixed>
	 */
	public static function buildDirectOfferAdvancedData(DbConnection $db, $buyerClubId, array $profile, array $player, $amount, array $buyerTeam) {
		$data = array(
			'contract_matches' => (int) getConfig('transferoffers_contract_matches', 3),
			'contract_salary' => max(1000, (int) ceil(((int) ($player['vertrag_gehalt'] ?? $player['w_staerke'] ?? 0)) * 1.1)),
		);
		$age = (int) ($player['age'] ?? 25);
		$mv = (int) ($player['marktwert'] ?? $player['marketvalue'] ?? 0);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$tryLoan = self::_shouldBuildLoanOffer($db, (int) $buyerClubId, $profile, $player, (int) $amount, $buyerTeam);
		if ($tryLoan) {
			$data['loan_enabled'] = '1';
			$data['loan_seasons'] = ($age <= 21 || $philosophy === 'talent') ? 2 : 1;
			$data['loan_fee'] = max(0, (int) round($amount * (($philosophy === 'budget') ? 0.08 : 0.12)));
			$data['loan_salary_share_pct'] = min(AiTransferConfigService::loanSalaryShareMaxPct(), ($philosophy === 'budget') ? 45 : 55);
			$data['loan_min_play_pct'] = self::_loanMinPlayPct($db, (int) $buyerClubId, $player);
			$data['loan_buy_option_price'] = max($amount, (int) round($mv * (AiTransferConfigService::loanBuyOptionPct() / 100)));
		}
		if (AiTransferConfigService::exchangeOfferEnabled()) {
			$exId = self::_pickExchangePlayerId($db, (int) $buyerClubId, $player, $profile);
			if ($exId > 0) {
				$data['exchange_out_ids'] = array($exId);
			}
		}
		return $data;
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $profile
	 * @return array<string,mixed>
	 */
	public static function buildListBidColumns(array $player, array $profile, $amount) {
		$cols = array(
			'installment_seasons' => '1',
			'loan_enabled' => '0',
		);
		$age = (int) ($player['age'] ?? 25);
		$mv = (int) ($player['marktwert'] ?? 0);
		if (self::_shouldBuildLoanOffer(null, 0, $profile, $player, (int) $amount, array())
				&& $age <= 24) {
			$cols['loan_enabled'] = '1';
			$cols['loan_seasons'] = '1';
			$cols['loan_fee'] = (string) max(0, (int) round($amount * 0.1));
			$cols['loan_salary_share_pct'] = (string) min(AiTransferConfigService::loanSalaryShareMaxPct(), 45);
			$cols['loan_min_play_pct'] = '20';
			$cols['loan_buy_option_price'] = (string) max($amount, (int) round($mv * (AiTransferConfigService::loanBuyOptionPct() / 100)));
		}
		return $cols;
	}

	private static function _shouldBuildLoanOffer($db, $buyerClubId, array $profile, array $player, $amount, array $buyerTeam) {
		$transferType = (string) ($player['transfer_type'] ?? '');
		$forceLoan = in_array($transferType, array('loan', 'loan_with_option'), true);
		if ($transferType === 'buy') {
			return false;
		}
		if (!class_exists('AdvancedTransferDataService')) {
			return false;
		}
		$age = (int) ($player['age'] ?? 25);
		$mv = (int) ($player['marktwert'] ?? $player['marketvalue'] ?? 0);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$needScore = (int) ($player['need_score'] ?? $player['priority_score'] ?? 0);
		$budget = (int) ($buyerTeam['team_budget'] ?? $buyerTeam['budget'] ?? 0);
		$budgetTooSmall = ($budget > 0 && $mv > 0 && $budget < (int) round($mv * 0.85));
		$shortTermNeed = ($needScore >= AiTransferConfigService::loanNeedScoreMin() || !empty($player['chain']));
		$developmentFit = ($age <= 23 || $philosophy === 'talent');
		$budgetFit = ($philosophy === 'budget' || $budgetTooSmall);
		if (!$forceLoan && !$shortTermNeed && !$developmentFit && !$budgetFit) {
			return false;
		}
		if ($mv > 0 && $amount < (int) round($mv * 0.25)) {
			return false;
		}
		return true;
	}

	private static function _loanMinPlayPct($db, $buyerClubId, array $player) {
		$strength = (int) ($player['w_staerke'] ?? $player['strength'] ?? 0);
		if (!$db || (int) $buyerClubId < 1) {
			return ($strength >= 70) ? 30 : 20;
		}
		$better = 0;
		$grp = AiTransferSquadAnalysisService::positionGroupForMain((string) ($player['position_main'] ?? ''));
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($grp);
		$in = self::_positionInSql($positions);
		if ($in !== '') {
			$q = @$db->connection->query('SELECT COUNT(*) AS c FROM spieler WHERE status = \'1\' AND verein_id = '
				. (int) $buyerClubId . ' AND position_main IN (' . $in . ') AND w_staerke >= ' . (int) ($strength + 3));
			if ($q) {
				$row = $q->fetch_array();
				$better = (int) ($row['c'] ?? 0);
				$q->free();
			}
		}
		if ($better >= 4) {
			return 10;
		}
		if ($better >= 2) {
			return 20;
		}
		return 30;
	}

	private static function _pickExchangePlayerId(DbConnection $db, $buyerClubId, array $targetPlayer, array $profile) {
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $buyerClubId)) {
			return 0;
		}
		$targetMainPos = (string) ($targetPlayer['position_main'] ?? '');
		$grp = AiTransferSquadAnalysisService::positionGroupForMain($targetMainPos);
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($grp);
		if (!count($positions)) {
			return 0;
		}
		$inSql = self::_positionInSql($positions);
		if ($inSql === '') {
			return 0;
		}
		$targetMv = max(1, (int) ($targetPlayer['marktwert'] ?? $targetPlayer['marketvalue'] ?? 0));
		$maxMv = (int) round($targetMv * (AiTransferConfigService::exchangeMaxMarketValueDiffPct() / 100));
		$squadBuffer = AiTransferConfigService::exchangeMinSquadBuffer();
		$q = @$db->connection->query(
			'SELECT id, w_staerke, marktwert, position_main FROM spieler WHERE status = \'1\' AND verein_id = ' . (int) $buyerClubId
			. ' AND unsellable != \'1\' AND transfermarkt != \'1\''
			. ' AND position_main IN (' . $inSql . ') AND marktwert <= ' . max(1, $maxMv)
			. ' ORDER BY w_staerke ASC, marktwert ASC LIMIT 8'
		);
		if (!$q) {
			return 0;
		}
		$pick = 0;
		while ($row = $q->fetch_array()) {
			if (self::_positionCount($db, $buyerClubId, (string) ($row['position_main'] ?? '')) <= $squadBuffer) {
				continue;
			}
			$pick = (int) ($row['id'] ?? 0);
			break;
		}
		$q->free();
		return $pick;
	}

	private static function _positionInSql(array $positions) {
		$in = array();
		foreach ($positions as $p) {
			$p = strtoupper(preg_replace('/[^A-Z]/', '', (string) $p));
			if ($p !== '') {
				$in[] = "'" . $p . "'";
			}
		}
		return count($in) ? implode(',', $in) : '';
	}

	private static function _positionCount(DbConnection $db, $clubId, $mainPos) {
		$grp = AiTransferSquadAnalysisService::positionGroupForMain($mainPos);
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($grp);
		$in = self::_positionInSql($positions);
		if ($in === '') {
			return 0;
		}
		$q = @$db->connection->query('SELECT COUNT(*) AS c FROM spieler WHERE status = \'1\' AND verein_id = '
			. (int) $clubId . ' AND position_main IN (' . $in . ')');
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}
}
