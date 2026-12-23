<?php

class YouthDirectTransferAcceptController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('youth_enabled') || !getConfig('transferoffers_enabled')) {
			return null;
		}
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		YouthTransfersDataService::ensureSchema($this->_db);
		$offerId = (int) $parameters['id'];
		$result = $this->_db->querySelect('*', 'youth_transfer_offer',
			'id = %d AND rejected_date = 0 AND admin_approval_pending = \'0\'', $offerId);
		$offer = $result->fetch_array();
		$result->free();
		if (!$offer || (int) $offer['receiver_club_id'] !== (int) $clubId) {
			throw new Exception(getMessage('error_page_not_found'));
		}

		$adv = array();
		if (isset($offer['advanced_json']) && strlen((string) $offer['advanced_json'])) {
			$decoded = json_decode((string) $offer['advanced_json'], true);
			if (is_array($decoded)) {
				$adv = $decoded;
			}
		}
		$offerLike = class_exists('YouthAdvancedTransferDataService')
			? YouthAdvancedTransferDataService::offerLikeFromAdvancedJson($adv)
			: array('loan_enabled' => '0');

		$youth = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, (int) $offer['youthplayer_id']);
		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($youth);

		$offerAmt = isset($offer['offer_amount']) ? (int) $offer['offer_amount'] : 0;
		$sellerClub = isset($offer['receiver_club_id']) ? (int) $offer['receiver_club_id'] : 0;
		$isEffectiveLoan = class_exists('AdvancedTransferDataService')
			&& AdvancedTransferDataService::bidShouldExecuteAsLoan($offerLike, $offerAmt, $sellerClub);
		$isPureLoan = $isEffectiveLoan
			&& ((int) ($offerLike['loan_buy_option_price'] ?? 0) <= 0)
			&& ((string) ($offerLike['loan_buy_obligation'] ?? '0') !== '1');
		if (!$isPureLoan) {
			$this->validateYouthPlayerAcceptance($mapped, $offer, $offerLike);
		}

		if ($offer['offer_player1'] || $offer['offer_player2']) {
			$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
			if ($offer['offer_player1']) {
				$this->checkExchangePlayer($offer['offer_player1'], $offer['sender_user_id'], $team['team_budget']);
			}
			if ($offer['offer_player2']) {
				$this->checkExchangePlayer($offer['offer_player2'], $offer['sender_user_id'], $team['team_budget']);
			}
		}

		$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $clubId);
		if ($teamSize < getConfig('transfermarket_min_teamsize')) {
			throw new Exception(getMessage('sell_player_teamsize_too_small', $teamSize));
		}

		if (getConfig('transferoffers_adminapproval_required')) {
			$this->_db->queryUpdate(array('admin_approval_pending' => '1'), 'youth_transfer_offer', 'id = %d', $offerId);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('transferoffer_accepted_title'),
				getMessage('transferoffer_accepted_message_approvalpending')));
			return null;
		}

		YouthTransfersDataService::executeYouthTransferFromOffer($this->_websoccer, $this->_db, $offerId);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('transferoffer_accepted_title'),
			getMessage('transferoffer_accepted_message')));

		return null;
	}

	private function checkExchangePlayer($playerId, $userId, $teamBudget) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player['player_pseudonym'])) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
		if ($player['player_transfermarket']) {
			throw new Exception(getMessage('transferoffer_accept_err_exchangeplayer_on_transfermarket', $playerName));
		}
		if ($player['team_user_id'] != $userId) {
			throw new Exception(getMessage('transferoffer_accept_err_exchangeplayer_notinteam', $playerName));
		}
		$minBudget = 40 * $player['player_contract_salary'];
		if ($teamBudget < $minBudget) {
			throw new Exception(getMessage('transferoffer_accept_err_exchangeplayer_salarytoohigh', $playerName));
		}
	}

	private function validateYouthPlayerAcceptance(array $player, array $offerRow, array $offerLike) {
		$offeredSalary = isset($offerLike['contract_salary']) && (int) $offerLike['contract_salary'] > 0
			? (int) $offerLike['contract_salary'] : (int) $player['player_contract_salary'];
		$offeredGoalBonus = isset($offerLike['contract_goal_bonus']) ? (int) $offerLike['contract_goal_bonus'] : (int) $player['player_contract_goalbonus'];
		$offeredSeasons = isset($offerLike['contract_matches']) ? (int) $offerLike['contract_matches'] : (int) getConfig('transferoffers_contract_matches');
		$offeredAppearance = isset($offerLike['contract_appearance_bonus']) ? (int) $offerLike['contract_appearance_bonus'] : 0;
		$offeredAssist = isset($offerLike['contract_assist_bonus']) ? (int) $offerLike['contract_assist_bonus'] : 0;
		$offeredTitle = isset($offerLike['contract_title_bonus']) ? (int) $offerLike['contract_title_bonus'] : 0;
		$offeredCleanSheet = isset($offerLike['contract_clean_sheet_bonus']) ? (int) $offerLike['contract_clean_sheet_bonus'] : 0;
		$offeredReleaseClause = isset($offerLike['contract_release_clause']) ? (int) $offerLike['contract_release_clause'] : 0;

		$satisfaction = isset($player['player_strength_satisfaction']) ? (int) $player['player_strength_satisfaction'] : 50;
		$strength = isset($player['player_strength']) ? (int) $player['player_strength'] : 50;
		$demandSeed = (($player['player_id'] * 37) + ($strength * 13)) % 11;
		$salaryFactor = 1.10 + ($demandSeed / 100);
		if ($satisfaction < 50) {
			$salaryFactor += 0.05;
		}
		$minSalary = (int) ceil(((int) $player['player_contract_salary']) * $salaryFactor);
		$baseSalary = (int) $player['player_contract_salary'];
		$goalFloor = ($player['player_position'] === 'striker' || $player['player_position'] === 'midfield') ? (int) ceil($baseSalary * 0.01) : (int) ceil($baseSalary * 0.004);
		$minGoalBonus = max((int) ceil(((int) $player['player_contract_goalbonus']) * (1.10 + (($demandSeed % 5) / 100))), $goalFloor);
		$minSeasons = max(1, min(6, (int) $player['player_contract_matches']));
		if ($satisfaction < 45) {
			$minSeasons = min(6, $minSeasons + 1);
		}
		$minAppearance = max((int) $player['player_contract_appearance_bonus'], (int) ceil($baseSalary * 0.008));
		$minAssist = max((int) $player['player_contract_assist_bonus'], (int) ceil($baseSalary * 0.006));
		$minTitle = max((int) $player['player_contract_title_bonus'], (int) ceil($baseSalary * 0.02));
		$minCleanSheet = max((int) $player['player_contract_clean_sheet_bonus'], (int) ceil($baseSalary * 0.007));
		$marketValue = isset($player["player_marketvalue"]) ? (int) $player["player_marketvalue"] : 0;
		$minReleaseClause = DirectTransferOfferModel::negotiableReleaseClauseFloor($player, $marketValue, $demandSeed, $satisfaction, $strength);

		$rejectMessage = '';
		if ($offeredSalary < (int) floor($minSalary * 0.85)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_salary');
		} elseif ($offeredGoalBonus < (int) floor($minGoalBonus * 0.80)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_goalbonus');
		} elseif ($offeredSeasons < (int) floor($minSeasons * 0.85)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_matches');
		} elseif ($offeredAppearance < (int) floor($minAppearance * 0.80)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_appearance_bonus');
		} elseif ($offeredAssist < (int) floor($minAssist * 0.80)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_assist_bonus');
		} elseif ($offeredTitle < (int) floor($minTitle * 0.80)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_title_bonus');
		} elseif ($offeredCleanSheet < (int) floor($minCleanSheet * 0.80)) {
			$rejectMessage = getMessage('transferoffer_player_rejected_clean_sheet_bonus');
		} elseif ($offeredReleaseClause > 300000000) {
			$rejectMessage = getMessage('transferoffer_player_rejected_release_clause');
		}
		if (!strlen($rejectMessage)) {
			$weights = array('salary' => 0.48, 'goal' => 0.12, 'appearance' => 0.08, 'assist' => 0.07, 'title' => 0.08, 'clean' => 0.07, 'release' => 0.03, 'matches' => 0.07);
			$score = 0.0;
			$score += $weights['salary'] * min(1.25, $offeredSalary / max(1, $minSalary));
			$score += $weights['goal'] * min(1.25, $offeredGoalBonus / max(1, $minGoalBonus));
			$score += $weights['appearance'] * min(1.25, $offeredAppearance / max(1, $minAppearance));
			$score += $weights['assist'] * min(1.25, $offeredAssist / max(1, $minAssist));
			$score += $weights['title'] * min(1.25, $offeredTitle / max(1, $minTitle));
			$score += $weights['clean'] * min(1.25, $offeredCleanSheet / max(1, $minCleanSheet));
			if ($minReleaseClause > 0) {
				$score += $weights['release'] * min(1.25, $offeredReleaseClause / max(1, max(1, $minReleaseClause)));
			} else {
				$score += $weights['release'] * 1.0;
			}
			$score += $weights['matches'] * min(1.25, $offeredSeasons / max(1, $minSeasons));
			$requiredScore = 0.93 + max(0, (55 - $satisfaction)) / 500;
			if ($score < $requiredScore) {
				$rejectMessage = getMessage('transferoffer_player_rejected_contract');
			}
		}

		if (strlen($rejectMessage)) {
			$this->_db->queryUpdate(
				array(
					'rejected_date' => (string) getNowAsTimestamp(),
					'rejected_message' => $rejectMessage,
					'rejected_allow_alternative' => '1',
				),
				'youth_transfer_offer',
				'id = %d',
				$offerRow['id']
			);
			throw new Exception($rejectMessage);
		}
	}
}
