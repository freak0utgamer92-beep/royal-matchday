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
 * @author Ingo Hofmann
 */
class DirectTransferOfferModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_player;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;

		$playerId = (int) $this->_websoccer->getRequestParameter("id");
		if ($playerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$this->_player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);

	}

	public function renderView() {
		return self::canSendOfferToPlayer($this->_websoccer, $this->_db, $this->_player);
	}

	/**
	 * Darf der eingeloggte User diesem Spieler ein Direktangebot senden?
	 */
	public static function canSendOfferToPlayer(WebSoccer $websoccer, DbConnection $db, array $player) {
		if (!getConfig('transferoffers_enabled')) {
			return false;
		}
		$userId = (int) $websoccer->getUser()->id;
		if ($userId < 1) {
			return false;
		}
		$buyerClubId = $websoccer->getUser()->getClubId($websoccer, $db);
		if ($buyerClubId === null || (int) $buyerClubId < 1) {
			return false;
		}
		if (isset($player['player_unsellable']) && (int) $player['player_unsellable'] === 1) {
			return false;
		}
		if (isset($player['player_transfermarket']) && (int) $player['player_transfermarket'] === 1) {
			return false;
		}
		if ((int) ($player['lending_owner_id'] ?? 0) > 0) {
			return false;
		}
		$teamUserId = (int) ($player['team_user_id'] ?? 0);
		if ($teamUserId > 0 && $teamUserId === $userId) {
			return false;
		}
		return DirectTransfersDataService::resolveSellerClubIdForIncomingOffer($db, $player) > 0;
	}

	public function getTemplateParameters() {
		DirectTransfersDataService::expireTimedOutOffers($this->_db, (int) $this->_websoccer->getUser()->id);
		$players = array();
		$players_exchange_in = array();
		$players_reserve = array();
		$players_exchange_in_reserve = array();

		if ($this->_websoccer->getRequestParameter("loadformdata")) {
			$players = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db,
					 $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db));
			$buyerClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($buyerClubId > 0 && class_exists('ReserveTeamsDataService')) {
				$linkedBuyer = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $buyerClubId);
				if ((int) ($linkedBuyer['reserve_club_id'] ?? 0) > 0) {
					$players_reserve = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, (int) $linkedBuyer['reserve_club_id']);
				}
			}
			$sellerClubId = isset($this->_player['effective_team_id']) ? (int) $this->_player['effective_team_id'] : (int) ($this->_player['team_id'] ?? 0);
			if ($sellerClubId > 0) {
				$players_exchange_in = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, $sellerClubId);
				if (class_exists('ReserveTeamsDataService')) {
					$linkedSeller = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $sellerClubId);
					if ((int) ($linkedSeller['reserve_club_id'] ?? 0) > 0) {
						$players_exchange_in_reserve = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, (int) $linkedSeller['reserve_club_id']);
					}
				}
				$targetPid = (int) ($this->_player['player_id'] ?? 0);
				if ($targetPid > 0 && is_array($players_exchange_in)) {
					foreach ($players_exchange_in as $pos => $plist) {
						if (!is_array($plist)) {
							continue;
						}
						$filtered = array();
						foreach ($plist as $pl) {
							if (!is_array($pl)) {
								continue;
							}
							if ((int) ($pl['id'] ?? 0) === $targetPid) {
								continue;
							}
							$filtered[] = $pl;
						}
						$players_exchange_in[$pos] = $filtered;
					}
				}
			}
		}

		$demands = self::computeContractDemandsForPlayer($this->_player);
		$sellerClubId = isset($this->_player['effective_team_id']) ? (int) $this->_player['effective_team_id'] : (int) ($this->_player['team_id'] ?? 0);
		$sellerIsAi = false;
		if ($sellerClubId > 0 && class_exists('AiTransferClubGuard')) {
			$sellerIsAi = AiTransferClubGuard::isComputerManagedClub($this->_db, $sellerClubId, $this->_websoccer);
		}
		return array(
			"players" => $players,
			"players_reserve" => $players_reserve,
			"players_exchange_in" => $players_exchange_in,
			"players_exchange_in_reserve" => $players_exchange_in_reserve,
			"player" => $this->_player,
			"contract_demands" => $demands,
			"direct_transfer_offer_mode" => self::resolveDirectTransferOfferMode($this->_websoccer),
			"seller_is_ai_club" => $sellerIsAi,
		);
	}

	/**
	 * UI mode for direct transfer form: buy vs loan (GET offer_mode or POST loan_enabled after validation).
	 *
	 * @param mixed $websoccer request context
	 * @return string 'buy'|'loan'
	 */
	public static function resolveDirectTransferOfferMode($websoccer) {
		$loanRaw = $websoccer->getRequestParameter("loan_enabled");
		if ($loanRaw !== null && $loanRaw !== "") {
			return ((string) $loanRaw === "1") ? "loan" : "buy";
		}
		$mode = $websoccer->getRequestParameter("offer_mode");
		if (is_string($mode) && strtolower($mode) === "loan") {
			return "loan";
		}
		return "buy";
	}

	/**
	 * Mindestanforderungen für ein Direktangebot (Profis; dieselbe Logik nutzt Jugend: map auf player_*).
	 *
	 * @param array $player wie von PlayersDataService::getPlayerById
	 * @return array
	 */
	public static function computeContractDemandsForPlayer(array $player) {
		$satisfaction = isset($player["player_strength_satisfaction"]) ? (int) $player["player_strength_satisfaction"] : 50;
		$strength = isset($player["player_strength"]) ? (int) $player["player_strength"] : 50;
		$playerId = (int) ($player["player_id"] ?? 0);
		$seed = abs((int) crc32($playerId . ':' . $strength . ':contract-profile'));
		$salaryFactor = 1.08 + (($seed % 8) / 100);
		if ($satisfaction < 50) {
			$salaryFactor += 0.05;
		}

		$currentSalary = isset($player["player_contract_salary"]) ? (int) $player["player_contract_salary"] : 0;
		$currentMatches = isset($player["player_contract_matches"]) ? (int) $player["player_contract_matches"] : 2;
		$baseSalary = max(1, $currentSalary);
		$position = strtoupper(trim((string) ($player['player_position_main'] ?? '')));
		$positionGroup = strtolower(trim((string) ($player['player_position'] ?? '')));
		$bonusPool = self::contractBonusPoolForPosition($position, $positionGroup);

		// Nicht jeder Spieler verlangt das komplette Praemienpaket. Die Anzahl ist
		// staerkeabhaengig, bleibt durch den Spieler-Seed aber dauerhaft individuell.
		if ($strength < 50) {
			$bonusCount = $seed % 2; // 0-1
		} elseif ($strength < 70) {
			$bonusCount = 1 + ($seed % 2); // 1-2
		} elseif ($strength < 85) {
			$bonusCount = 1 + ($seed % 3); // 1-3
		} else {
			$bonusCount = ($seed % 5 === 0) ? 0 : 1 + ($seed % 2); // Topspieler: oft Gehalt statt Bonus-Sammelsurium
		}
		if ($seed % 13 === 0) {
			$bonusCount = 0; // stabile Ausnahme: reiner Grundgehaltsvertrag
		}
		$bonusCount = min($bonusCount, count($bonusPool));
		$offset = count($bonusPool) > 0 ? (($seed >> 4) % count($bonusPool)) : 0;
		$activeBonuses = array();
		for ($i = 0; $i < $bonusCount; $i++) {
			$activeBonuses[] = $bonusPool[($offset + $i) % count($bonusPool)];
		}

		// Seltene, aber nachvollziehbare Ausnahme: offensivstarke Verteidiger oder
		// ausweichende Stuermer koennen eine untypische Praemie bevorzugen.
		if ($bonusCount > 0 && $seed % 19 === 0) {
			$exception = in_array($position, array('TW', 'IV'), true) ? 'goal_bonus' : 'clean_sheet_bonus';
			$activeBonuses[$bonusCount - 1] = $exception;
		}
		$activeBonuses = array_values(array_unique($activeBonuses));
		if (count($activeBonuses) === 0) {
			$salaryFactor += 0.04 + (($seed % 4) / 100);
		}

		$minSalary = (int) ceil($currentSalary * $salaryFactor);
		$minMatches = max(1, min(6, $currentMatches + (($satisfaction < 45) ? 1 : 0)));
		$marketValue = isset($player["player_marketvalue"]) ? (int) $player["player_marketvalue"] : 0;
		$releaseWanted = (($seed >> 7) % 4 === 0);
		$minReleaseClause = $releaseWanted ? self::negotiableReleaseClauseFloor($player, $marketValue, $seed % 11, $satisfaction, $strength) : 0;
		$current = array(
			'goal_bonus' => (int) ($player['player_contract_goalbonus'] ?? 0),
			'appearance_bonus' => (int) ($player['player_contract_appearance_bonus'] ?? 0),
			'assist_bonus' => (int) ($player['player_contract_assist_bonus'] ?? 0),
			'title_bonus' => (int) ($player['player_contract_title_bonus'] ?? 0),
			'clean_sheet_bonus' => (int) ($player['player_contract_clean_sheet_bonus'] ?? 0),
		);
		$rates = self::contractBonusRatesForPosition($position, $positionGroup);
		$demands = array(
			"salary" => $minSalary,
			"goal_bonus" => 0,
			"appearance_bonus" => 0,
			"assist_bonus" => 0,
			"title_bonus" => 0,
			"clean_sheet_bonus" => 0,
			"release_clause" => max(0, (int) $minReleaseClause),
			"matches" => $minMatches,
		);
		foreach ($activeBonuses as $bonusKey) {
			$floor = (int) ceil($baseSalary * (float) ($rates[$bonusKey] ?? 0.006));
			$demands[$bonusKey] = max((int) ceil(($current[$bonusKey] ?? 0) * (1.08 + (($seed % 7) / 100))), $floor);
		}

		$weights = array('salary' => 0, 'goal_bonus' => 0, 'appearance_bonus' => 0, 'assist_bonus' => 0, 'title_bonus' => 0, 'clean_sheet_bonus' => 0, 'release_clause' => 0, 'matches' => 10);
		$bonusWeight = count($activeBonuses) > 0 ? (int) floor(min(30, 10 + count($activeBonuses) * 6) / count($activeBonuses)) : 0;
		foreach ($activeBonuses as $bonusKey) {
			$weights[$bonusKey] = $bonusWeight;
		}
		if ($minReleaseClause > 0) {
			$weights['release_clause'] = 5;
		}
		$weights['salary'] = 100 - array_sum($weights);
		$demands['weights'] = $weights;
		$demands['active_bonuses'] = $activeBonuses;
		return $demands;
	}

	private static function contractBonusPoolForPosition($position, $positionGroup) {
		if ($position === 'TW' || $positionGroup === 'goalkeeper') {
			return array('clean_sheet_bonus', 'appearance_bonus', 'title_bonus');
		}
		if ($position === 'IV') {
			return array('appearance_bonus', 'clean_sheet_bonus', 'title_bonus');
		}
		if (in_array($position, array('LV', 'RV', 'LAV', 'RAV'), true) || $positionGroup === 'defence') {
			return array('appearance_bonus', 'clean_sheet_bonus', 'assist_bonus', 'title_bonus');
		}
		if (in_array($position, array('DM', 'ZDM'), true)) {
			return array('appearance_bonus', 'title_bonus', 'clean_sheet_bonus', 'assist_bonus');
		}
		if (in_array($position, array('ZM', 'ZOM', 'LM', 'RM', 'LF', 'RF'), true) || $positionGroup === 'midfield') {
			return array('appearance_bonus', 'assist_bonus', 'goal_bonus', 'title_bonus');
		}
		if (in_array($position, array('ST', 'MS', 'HS'), true) || $positionGroup === 'striker') {
			return array('goal_bonus', 'appearance_bonus', 'title_bonus', 'assist_bonus');
		}
		return array('appearance_bonus', 'title_bonus');
	}

	private static function contractBonusRatesForPosition($position, $positionGroup) {
		$rates = array('goal_bonus' => 0.006, 'appearance_bonus' => 0.008, 'assist_bonus' => 0.006, 'title_bonus' => 0.020, 'clean_sheet_bonus' => 0.008);
		if ($position === 'TW' || $positionGroup === 'goalkeeper') {
			$rates['clean_sheet_bonus'] = 0.014;
		} elseif ($position === 'IV' || $positionGroup === 'defence') {
			$rates['clean_sheet_bonus'] = 0.011;
			$rates['goal_bonus'] = 0.003;
		} elseif (in_array($position, array('ST', 'MS', 'HS'), true) || $positionGroup === 'striker') {
			$rates['goal_bonus'] = 0.016;
		} elseif (in_array($position, array('ZOM', 'LM', 'RM', 'LF', 'RF'), true)) {
			$rates['assist_bonus'] = 0.011;
			$rates['goal_bonus'] = 0.010;
		}
		return $rates;
	}

	private function _computeDemands($player) {
		return self::computeContractDemandsForPlayer($player);
	}

	/**
	 * Ausstiegsklausel in Angeboten/Verlängerung: nur fordern, wenn im Vertrag wirklich eine Klausel steht.
	 * Ohne vertragliche Klausel kein künstlicher Mindestwert aus dem Marktwert.
	 *
	 * @param array $player Spielerdaten (player_contract_release_clause, player_id, …)
	 * @param int $marketValue ggf. bereits berechneter Marktwert
	 * @param int $seed 0..10 wie bei computeContractDemandsForPlayer
	 * @param int $satisfaction
	 * @param int $strength
	 * @return int 0 oder Mindestwert bis 300000000
	 */
	public static function negotiableReleaseClauseFloor(array $player, $marketValue, $seed, $satisfaction, $strength) {
		$contractRc = (int) ($player["player_contract_release_clause"] ?? 0);
		if ($contractRc < 1) {
			return 0;
		}
		$marketValue = (int) $marketValue;
		$releasePreference = (((int) $seed) + (int) $satisfaction + (int) $strength) % 4;
		if ($releasePreference === 0) {
			$minReleaseClause = 0;
		} elseif ($releasePreference === 1) {
			$minReleaseClause = max($contractRc, (int) round($marketValue * 0.8));
		} elseif ($releasePreference === 2) {
			$minReleaseClause = max($contractRc, (int) round($marketValue));
		} else {
			$minReleaseClause = max($contractRc, (int) round($marketValue * 1.2));
		}
		return min(300000000, (int) $minReleaseClause);
	}

}

?>
