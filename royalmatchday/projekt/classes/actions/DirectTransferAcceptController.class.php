<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Accepts a direct tranfer offer, if valid.
 *
 * @author Ingo Hofmann
 */
class DirectTransferAcceptController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		TransferNegotiationService::assertRoomPost();

		// check if feature is enabled
		if (!getConfig("transferoffers_enabled")) {
			return;
		}

		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $this->_websoccer->getUser()->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}

		// Seller may accept an offer; transfer blocks are enforced on the buying side in transfer execution.

		// get offer information
		$result = $this->_db->querySelect("*","transfer_offer", "id = %d AND rejected_date = 0 AND admin_approval_pending = '0'",
				$parameters["id"]);
		$offer = $result->fetch_array();
		$result->free();
		if (!$offer) {
			throw new Exception(getMessage('transferoffer_err_request_not_found'));
		}
		if ((int) $offer['receiver_club_id'] !== (int) $clubId) {
			throw new Exception(getMessage('transferoffer_err_request_not_found'));
		}

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $offer["player_id"]);

		// Vertragskonditionen existieren in Phase 1 noch nicht; der Spieler wird separat gefragt.

		$bundle = DirectTransfersDataService::exchangeIdsFromOfferRow($offer);
		$exOut = $bundle["out"];
		$exIn = $bundle["in"];
		if (count($exOut) || count($exIn)) {
			$sellerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
			$buyerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $offer["sender_club_id"]);
			foreach ($exOut as $pid) {
				$pid = (int) $pid;
				if ($pid > 0) {
					$this->checkExchangePlayer($pid, $offer["sender_user_id"], $sellerTeam["team_budget"]);
				}
			}
			foreach ($exIn as $pid) {
				$pid = (int) $pid;
				if ($pid > 0) {
					$this->checkIncomingExchangePlayerAccept($pid, $this->_websoccer->getUser()->id, $buyerTeam["team_budget"]);
				}
			}
		}

		// Minimum squad after execution (seller loses target + incoming exchange players, gains outgoing from buyer).
		$minTeam = (int) getConfig("transfermarket_min_teamsize");
		$sellerSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $clubId);
		$buyerSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $offer["sender_club_id"]);
		$outC = count($exOut);
		$inC = count($exIn);
		if (($sellerSize - 1 - $inC + $outC) < $minTeam) {
			throw new Exception(getMessage("transferoffer_accept_err_seller_team_too_small_after"));
		}
		$buyerDelta = 1 + $inC - $outC;
		if ($buyerDelta < 0 && ($buyerSize + $buyerDelta) < $minTeam) {
			throw new Exception(getMessage("transferoffer_accept_err_buyer_team_too_small_after"));
		}

		if (!TransferNegotiationService::acceptClub($this->_websoccer, $this->_db, (int) $parameters['id'], (int) $this->_websoccer->getUser()->id, (string) $this->_websoccer->getRequestParameter('club_revision'))) {
			throw new Exception(getMessage('transferoffer_err_request_not_found'));
		}
		$acceptedOffer = TransferNegotiationService::getOffer($this->_db, (int) $parameters['id']);
		$showCompletionPresentation = false;
		if ($acceptedOffer && (string) ($acceptedOffer['player_status'] ?? '') === 'accepted') {
			$status = TransferNegotiationService::complete($this->_websoccer, $this->_db, (int) $parameters['id'], (int) $acceptedOffer['sender_user_id']);
			if (!$status) {
				throw new Exception('Der Transfer konnte nicht abgeschlossen werden.');
			}
			$isLoan = !TransferNegotiationService::offerRequiresPlayerContract($acceptedOffer);
			$this->_websoccer->addFrontMessage(new FrontMessage(
				MESSAGE_TYPE_SUCCESS,
				$isLoan ? 'Reine Leihe angenommen' : 'Transfer angenommen',
				$status === 'completed'
					? ($isLoan ? 'Die Leihe wurde ohne zusätzliche Vertragsverhandlung abgeschlossen.' : 'Der Transfer wurde ohne zusätzliche Spielerverhandlung abgeschlossen.')
					: 'Der Transfer wartet auf die Adminfreigabe.'
			));
			$showCompletionPresentation = ($status === 'completed');
		} else {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Vereinsangebot angenommen', 'Der Käufer kann nun mit dem Spieler über den Vertrag verhandeln.'));
		}

		if (class_exists('ManagerActivityService')) {
			ManagerActivityService::record($this->_websoccer, $this->_db, (int) $this->_websoccer->getUser()->id, 'transfer_accept', array(
				'offer_id' => (int) $parameters['id'],
			));
		}

		// Reine Leihen enden weiterhin ohne separates Vertragsangebot. Nach ihrem
		// Abschluss zeigen wir jedoch die Spielervorstellung auf der stabilen
		// Verhandlungsroute statt die inzwischen geloeschte Angebots-ID erneut zu
		// laden.
		if ($showCompletionPresentation) {
			if (class_exists('PageDiagnosticsHelper') && method_exists('PageDiagnosticsHelper', 'stashFrontMessagesForRedirect')) {
				PageDiagnosticsHelper::stashFrontMessagesForRedirect($this->_websoccer);
			}
			$url = $this->_websoccer->getInternalUrl('transfer-negotiation', 'offer_id=' . (int) $parameters['id'] . '&completed=1'
				. ($this->_websoccer->getRequestParameter('fmpad_room') === '1' ? '&fmpad_room=1' : ''));
			while (ob_get_level() > 0) { ob_end_clean(); }
			if (!headers_sent()) {
				header('Location: ' . $url, true, 303);
				exit;
			}
			return 'transfer-negotiation';
		}

		return null;
	}

	private function checkExchangePlayer($playerId, $userId, $teamBudget) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player["player_pseudonym"])) ? $player["player_pseudonym"] : $player["player_firstname"] . " " . $player["player_lastname"];

		// Check if player is moved to tranfermarket
		if ($player["player_transfermarket"]) {
			throw new Exception(getMessage("transferoffer_accept_err_exchangeplayer_on_transfermarket", $playerName));
		}

		// Check if player is still playing for the user (might have changed)
		if ($player["team_user_id"] != $userId) {
			throw new Exception(getMessage("transferoffer_accept_err_exchangeplayer_notinteam", $playerName));
		}

		// check if user can afford player
		$minBudget = 40 * $player["player_contract_salary"];
		if ($teamBudget < $minBudget) {
			throw new Exception(getMessage("transferoffer_accept_err_exchangeplayer_salarytoohigh", $playerName));
		}
	}

	/**
	 * Seller-side check: incoming exchange players must still belong to the accepting manager; buyer must afford salary.
	 */
	private function checkIncomingExchangePlayerAccept($playerId, $sellerUserId, $buyerBudget) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player["player_pseudonym"])) ? $player["player_pseudonym"] : $player["player_firstname"] . " " . $player["player_lastname"];

		if ($player["player_transfermarket"]) {
			throw new Exception(getMessage("transferoffer_accept_err_exchangeplayer_on_transfermarket", $playerName));
		}

		if ($player["team_user_id"] != $sellerUserId) {
			throw new Exception(getMessage("transferoffer_accept_err_incoming_exchangeplayer_notinteam", $playerName));
		}

		$minBudget = 40 * $player["player_contract_salary"];
		if ($buyerBudget < $minBudget) {
			throw new Exception(getMessage("transferoffer_accept_err_incoming_exchangeplayer_buyer_salary", $playerName));
		}
	}

	private function validatePlayerAcceptance(array $player, array &$offer) {
		$offeredSalary = isset($offer["contract_salary"]) && (int) $offer["contract_salary"] > 0
			? (int) $offer["contract_salary"] : (int) $player["player_contract_salary"];
		$offeredGoalBonus = isset($offer["contract_goal_bonus"]) ? (int) $offer["contract_goal_bonus"] : (int) $player["player_contract_goalbonus"];
		$offeredSeasons = isset($offer["contract_matches"]) ? (int) $offer["contract_matches"] : (int) getConfig("transferoffers_contract_matches");
		$offeredAppearance = isset($offer["contract_appearance_bonus"]) ? (int) $offer["contract_appearance_bonus"] : 0;
		$offeredAssist = isset($offer["contract_assist_bonus"]) ? (int) $offer["contract_assist_bonus"] : 0;
		$offeredTitle = isset($offer["contract_title_bonus"]) ? (int) $offer["contract_title_bonus"] : 0;
		$offeredCleanSheet = isset($offer["contract_clean_sheet_bonus"]) ? (int) $offer["contract_clean_sheet_bonus"] : 0;
		$offeredReleaseClause = isset($offer["contract_release_clause"]) ? (int) $offer["contract_release_clause"] : 0;

		$satisfaction = isset($player["player_strength_satisfaction"]) ? (int) $player["player_strength_satisfaction"] : 50;
		$strength = isset($player["player_strength"]) ? (int) $player["player_strength"] : 50;
		$demandSeed = (($player["player_id"] * 37) + ($strength * 13)) % 11;
		$salaryFactor = 1.10 + ($demandSeed / 100); // 1.10 - 1.20
		if ($satisfaction < 50) {
			$salaryFactor += 0.05;
		}
		$minSalary = (int) ceil(((int) $player["player_contract_salary"]) * $salaryFactor);
		$baseSalary = (int) $player["player_contract_salary"];
		$goalFloor = ($player["player_position"] === "striker" || $player["player_position"] === "midfield") ? (int) ceil($baseSalary * 0.01) : (int) ceil($baseSalary * 0.004);
		$minGoalBonus = max((int) ceil(((int) $player["player_contract_goalbonus"]) * (1.10 + (($demandSeed % 5) / 100))), $goalFloor);
		$minSeasons = max(1, min(6, (int) $player["player_contract_matches"]));
		if ($satisfaction < 45) {
			$minSeasons = min(6, $minSeasons + 1);
		}
		$minAppearance = max((int) $player["player_contract_appearance_bonus"], (int) ceil($baseSalary * 0.008));
		$minAssist = max((int) $player["player_contract_assist_bonus"], (int) ceil($baseSalary * 0.006));
		$minTitle = max((int) $player["player_contract_title_bonus"], (int) ceil($baseSalary * 0.02));
		$minCleanSheet = max((int) $player["player_contract_clean_sheet_bonus"], (int) ceil($baseSalary * 0.007));
		$marketValue = isset($player["player_marketvalue"]) ? (int) $player["player_marketvalue"] : 0;
		$minReleaseClause = DirectTransferOfferModel::negotiableReleaseClauseFloor($player, $marketValue, $demandSeed, $satisfaction, $strength);

		$rejectMessage = "";
		if ($offeredSalary < (int) floor($minSalary * 0.85)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_salary");
		} elseif ($offeredGoalBonus < (int) floor($minGoalBonus * 0.80)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_goalbonus");
		} elseif ($offeredSeasons < (int) floor($minSeasons * 0.85)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_matches");
		} elseif ($offeredAppearance < (int) floor($minAppearance * 0.80)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_appearance_bonus");
		} elseif ($offeredAssist < (int) floor($minAssist * 0.80)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_assist_bonus");
		} elseif ($offeredTitle < (int) floor($minTitle * 0.80)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_title_bonus");
		} elseif ($offeredCleanSheet < (int) floor($minCleanSheet * 0.80)) {
			$rejectMessage = getMessage("transferoffer_player_rejected_clean_sheet_bonus");
		} elseif ($offeredReleaseClause > 300000000) {
			$rejectMessage = getMessage("transferoffer_player_rejected_release_clause");
		}
		if (!strlen($rejectMessage)) {
			$weights = array("salary" => 0.48, "goal" => 0.12, "appearance" => 0.08, "assist" => 0.07, "title" => 0.08, "clean" => 0.07, "release" => 0.03, "matches" => 0.07);
			$score = 0.0;
			$score += $weights["salary"] * min(1.25, $offeredSalary / max(1, $minSalary));
			$score += $weights["goal"] * min(1.25, $offeredGoalBonus / max(1, $minGoalBonus));
			$score += $weights["appearance"] * min(1.25, $offeredAppearance / max(1, $minAppearance));
			$score += $weights["assist"] * min(1.25, $offeredAssist / max(1, $minAssist));
			$score += $weights["title"] * min(1.25, $offeredTitle / max(1, $minTitle));
			$score += $weights["clean"] * min(1.25, $offeredCleanSheet / max(1, $minCleanSheet));
			if ($minReleaseClause > 0) {
				$score += $weights["release"] * min(1.25, $offeredReleaseClause / max(1, max(1, $minReleaseClause)));
			} else {
				$score += $weights["release"] * 1.0;
			}
			$score += $weights["matches"] * min(1.25, $offeredSeasons / max(1, $minSeasons));
			$requiredScore = 0.93 + max(0, (55 - $satisfaction)) / 500;
			if ($score < $requiredScore) {
				$rejectMessage = getMessage("transferoffer_player_rejected_contract");
			}
		}

		if (strlen($rejectMessage)) {
			$this->_db->queryUpdate(
				array(
					"rejected_date" => getNowAsTimestamp(),
					"rejected_message" => $rejectMessage,
					"rejected_allow_alternative" => "1"
				),
				"transfer_offer",
				"id = %d",
				$offer["id"]
			);
			if (class_exists('SocialFeedDataService')) {
				try {
					SocialFeedDataService::publishTransferOfferEnded($this->_websoccer, $this->_db, (int) $offer['id'], 'player');
				} catch (Exception $e) {
					// optional
				}
			}
			throw new Exception($rejectMessage);
		}
	}

}

?>
