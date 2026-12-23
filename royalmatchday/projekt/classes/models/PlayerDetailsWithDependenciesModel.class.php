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
class PlayerDetailsWithDependenciesModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {

		$playerId = (int) $this->_websoccer->getRequestParameter("id");
		if ($playerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (!LeagueVisibilityService::canUserSeePlayer($this->_db,$playerId,$this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);

		// Staerke-Delta des letzten Ligaspiels fuer die Entwicklungsanzeige lesen.
		// strength_last_change wird von DataUpdateSimulatorObserver nach dem MVSSS-Call geschrieben.
		$_slcRes = @$this->_db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'strength_last_change'");
		if ($_slcRes && $_slcRes->num_rows > 0) {
			$_slcRes->free();
			$_strRow = $this->_db->querySelect('strength_last_change', 'spieler', 'id = %d', $playerId, 1);
			$_strR = $_strRow->fetch_array();
			$_strRow->free();
			$hasMatches=(int)($player['player_season_matches']??0)>0 || (int)($player['player_total_matches']??0)>0;
			$player['dev_last_match_change']=$hasMatches && isset($_strR['strength_last_change'])?(float)$_strR['strength_last_change']:null;
		}

		if (!isset($player["player_id"])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (class_exists('LanguagesDataService')) {
			try {
				LanguagesDataService::attachProfileLanguageDisplay($this->_db, $player);
			} catch (Exception $e) {
				// fail open
			}
		}

		$ppTeamLogo = '';
		if (class_exists('TeamsDataService')) {
			$tid = isset($player['team_id']) ? (int) $player['team_id'] : 0;
			if ($tid > 0) {
				$t = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $tid);
				$ppTeamLogo = isset($t['team_logo']) ? (string) $t['team_logo'] : '';
			}
		}

		if (class_exists("PlayerAttributeDefinitionService")) {
			$row = array("position_main" => isset($player["player_position_main"]) ? $player["player_position_main"] : "");
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = "player_pa_" . $pai;
				$row["pa_" . $pai] = isset($player[$pk]) ? $player[$pk] : 50;
			}
			$player["player_attribute_rows"] = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($row);
		} else {
			$player["player_attribute_rows"] = array();
		}
		if (class_exists("PlayerGlobalAttributeService")) {
			$player["player_global_attribute_categories"] = PlayerGlobalAttributeService::getCategoryRowsForPlayer(
				$player,
				$player["player_attribute_rows"]
			);
		} else {
			$player["player_global_attribute_categories"] = array();
		}

		$player["player_confidence_effective"] = isset($player["player_self_confidence"]) ? (int) $player["player_self_confidence"] : 50;
		$player["player_confidence_effects_rows"] = array();
		if (class_exists('PlayerConfidenceService')) {
			PlayerConfidenceService::ensureSchema($this->_db);
			$base = isset($player["player_self_confidence"]) ? (int) $player["player_self_confidence"] : 50;
			$fx = isset($player["player_self_confidence_effects"]) ? $player["player_self_confidence_effects"] : '';
			$player["player_confidence_effective"] = PlayerConfidenceService::effectiveValue($base, PlayerConfidenceService::decodeEffects($fx));
			$player["player_confidence_effects_rows"] = PlayerConfidenceService::effectRowsForProfile($fx, $this->_i18n);
		}

		$grades = $this->_getGrades($playerId);

		// Compact profile payload for the redesigned player dashboard.
		$profileNextMatch = array();
		$profileTeamId = isset($player['team_id']) ? (int) $player['team_id'] : 0;
		if ($profileTeamId > 0 && class_exists('MatchesDataService')) {
			try {
				$profileNextMatches = MatchesDataService::getNextMatches($this->_websoccer, $this->_db, $profileTeamId, 1);
				if (is_array($profileNextMatches) && count($profileNextMatches)) {
					$profileNextMatch = $profileNextMatches[0];
				}
			} catch (Exception $e) {
				$profileNextMatch = array();
			}
		}

		$profileAttributeSummary = array('strongest' => array(), 'weakest' => array(), 'categories' => array());
		$profileAttributeValues = array();
		foreach ($player['player_global_attribute_categories'] as $profileCategory) {
			$profileAttributeSummary['categories'][] = array(
				'label' => isset($profileCategory['label']) ? $profileCategory['label'] : '',
				'average' => isset($profileCategory['average']) ? (int) $profileCategory['average'] : 0,
			);
			if (!empty($profileCategory['items']) && is_array($profileCategory['items'])) {
				foreach ($profileCategory['items'] as $profileAttribute) {
					$profileAttributeValues[] = array(
						'label' => isset($profileAttribute['label']) ? $profileAttribute['label'] : '',
						'value' => isset($profileAttribute['value']) ? (int) $profileAttribute['value'] : 0,
					);
				}
			}
		}
		if (count($profileAttributeValues)) {
			usort($profileAttributeValues, function ($a, $b) { return $b['value'] - $a['value']; });
			$profileAttributeSummary['strongest'] = $profileAttributeValues[0];
			$profileAttributeSummary['weakest'] = $profileAttributeValues[count($profileAttributeValues) - 1];
		}

		// Include loan-start rows: otherwise a player with only market/direkt-Leihen has an empty "Transferhistorie".
		$transfers = TransfermarketDataService::getCompletedTransfersOfPlayer($this->_websoccer, $this->_db, $playerId, false);
		$loanHistory = array();
		// Do not INNER JOIN `transfer`: log timestamps/clubs can diverge slightly; `player_loan_contract` is authoritative.
		$lres = $this->_db->querySelect(
			'L.*, LEN.name AS lender_name, BOR.name AS borrower_name',
			'player_loan_contract AS L INNER JOIN verein AS LEN ON LEN.id = L.lender_team_id INNER JOIN verein AS BOR ON BOR.id = L.borrower_team_id',
			'L.player_id = %d ORDER BY L.id DESC',
			$playerId
		);
		while ($row = $lres->fetch_array()) {
			$row['buy_option_paid'] = 0;
			$row['buy_option_open'] = 0;
			$row['buy_obligation_paid'] = 0;
			$row['buy_obligation_open'] = 0;
			if (class_exists('AdvancedTransferDataService')) {
				if ((int) $row['buy_option_price'] > 0) {
					$optProgress = AdvancedTransferDataService::getInstallmentProgressForTransfer(
						$this->_websoccer, $this->_db, $playerId, (int) $row['lender_team_id'], (int) $row['borrower_team_id'],
						(int) $row['buy_option_price'], (int) $row['start_ts']
					);
					$optTotal = max(1, (int) (isset($row['buy_option_installment_seasons']) ? $row['buy_option_installment_seasons'] : 1));
					if ($optProgress) {
						$row['buy_option_paid'] = (int) $optProgress['paid'];
						$row['buy_option_open'] = (int) $optProgress['open'];
					} elseif ((string) $row['status'] === 'completed_buy_option') {
						$row['buy_option_paid'] = $optTotal;
						$row['buy_option_open'] = 0;
					} else {
						$row['buy_option_paid'] = 0;
						$row['buy_option_open'] = $optTotal;
					}
				}
				if ((string) $row['buy_obligation'] === '1' && (int) $row['buy_obligation_price'] > 0) {
					$oblProgress = AdvancedTransferDataService::getInstallmentProgressForTransfer(
						$this->_websoccer, $this->_db, $playerId, (int) $row['lender_team_id'], (int) $row['borrower_team_id'],
						(int) $row['buy_obligation_price'], (int) $row['start_ts']
					);
					$oblTotal = max(1, (int) (isset($row['buy_obligation_installment_seasons']) ? $row['buy_obligation_installment_seasons'] : 1));
					if ($oblProgress) {
						$row['buy_obligation_paid'] = (int) $oblProgress['paid'];
						$row['buy_obligation_open'] = (int) $oblProgress['open'];
					} elseif ((string) $row['status'] === 'completed_buy_obligation' || ((string) $row['status'] === 'completed' && (string) $row['buy_obligation'] === '1')) {
						$row['buy_obligation_paid'] = $oblTotal;
						$row['buy_obligation_open'] = 0;
					} else {
						$row['buy_obligation_paid'] = 0;
						$row['buy_obligation_open'] = $oblTotal;
					}
				}
			}
			$loanHistory[] = $row;
		}
		$lres->free();
		$activeLoan = null;
		$ares = $this->_db->querySelect('L.*, LEN.name AS lender_name, LEN.bild AS lender_logo, BOR.name AS borrower_name',
			'player_loan_contract AS L INNER JOIN verein AS LEN ON LEN.id = L.lender_team_id INNER JOIN verein AS BOR ON BOR.id = L.borrower_team_id',
			"L.player_id = %d AND L.status = 'active'", $playerId);
		if ($ares && ($activeLoan = $ares->fetch_array())) {
			$activeLoan['loan_seasons_remaining'] = (int) ($activeLoan['loan_seasons_remaining'] ?? $activeLoan['loan_seasons']);
		}
		if ($ares) $ares->free();

		$injuryHistory = array();
		if (class_exists('InjuriesDataService')) {
			try {
				$injuryHistory = InjuriesDataService::getHistoryByPlayer($this->_db, $playerId, 100);
				if (!count($injuryHistory)) {
					InjuriesDataService::ensureLegacyHistoryForPlayer($this->_db, (int) $playerId);
					$injuryHistory = InjuriesDataService::getHistoryByPlayer($this->_db, $playerId, 100);
				}
			} catch (Exception $e) {
				$injuryHistory = array();
			}
		}

		$mvChart = array('has_data' => false);
		if (class_exists('PlayerMarketValueHistoryService')) {
			try {
				$mvChart = PlayerMarketValueHistoryService::getChartPayloadForPlayer($this->_websoccer, $this->_db, $playerId, $this->_i18n);
			} catch (Exception $e) {
				$mvChart = array('has_data' => false);
			}
		}

		$emptyTotals = class_exists('PlayerProfileStatsService')
			? PlayerProfileStatsService::getEmptyTotals()
			: array(
				'comp_label' => '',
				'matches' => 0,
				'goals' => 0,
				'assists' => 0,
				'yellow' => 0,
				'yellow_red' => 0,
				'red' => 0,
				'sub_in' => 0,
				'sub_out' => 0,
				'minutes' => 0,
				'grade_avg' => 0.0,
				'goals_against' => 0,
				'clean_sheets' => 0,
				'elf_des_tages' => null,
				'spieler_des_spiels' => null,
			);
		$profileSeasonStats = array('rows' => array(), 'totals' => $emptyTotals);
		$profileCareerStats = array('rows' => array(), 'totals' => $emptyTotals);
		$profileStatsIsGk = false;
		$matchDataSeasonId = 0;
		$matchDataSeasonIds = array();
		$matchDataScope = (string) $this->_websoccer->getRequestParameter('md_scope');
		if (!in_array($matchDataScope, array('gesamt', 'national', 'international', 'nationalteam'), true)) {
			$matchDataScope = 'gesamt';
		}
		$matchDataComp = trim((string) $this->_websoccer->getRequestParameter('md_comp'));
		$matchDataCompetitions = array();
		$matchDataMatches = array();
		$matchDataByScope = array(
			'gesamt' => array(),
			'national' => array(),
			'international' => array(),
			'nationalteam' => array(),
		);
		$statsDetailOpen = (int) $this->_websoccer->getRequestParameter('stats_detail') === 1;
		$statsDetailSeasonId = (int) $this->_websoccer->getRequestParameter('stats_season');
		$statsDetailTeamId = (int) $this->_websoccer->getRequestParameter('stats_team');
		$statsDetailCompetition = trim((string) $this->_websoccer->getRequestParameter('stats_comp'));
		$statsDetailSeasons = array();
		$statsDetailTeams = array();
		$statsDetailCompetitions = array();
		$statsDetail = array('totals' => $emptyTotals, 'competitions' => array(), 'positions' => array());
		$playerStatsIconBase = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/img/player-stats/';
		$playerStatsLeagueUploadBase = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/league/';
		if (class_exists('PlayerProfileStatsService')) {
			$profileStatsIsGk = PlayerProfileStatsService::isGoalkeeperRow($player);
			$profileSeasonStats = PlayerProfileStatsService::getCompetitionStats($this->_db, $playerId, true);
			$profileCareerStats = PlayerProfileStatsService::getCompetitionStats($this->_db, $playerId, false);
			$matchDataSeasonIds = PlayerProfileStatsService::getAvailableSeasonIds($this->_db, $playerId);
			$requestedSeason = (int) $this->_websoccer->getRequestParameter('md_season');
			if ($requestedSeason > 0 && in_array($requestedSeason, $matchDataSeasonIds, true)) {
				$matchDataSeasonId = $requestedSeason;
			} else {
				$currentSeasonId = PlayerProfileStatsService::getCurrentSeasonId($this->_db);
				if ($currentSeasonId > 0 && in_array($currentSeasonId, $matchDataSeasonIds, true)) {
					$matchDataSeasonId = $currentSeasonId;
				} elseif (count($matchDataSeasonIds)) {
					$matchDataSeasonId = (int) $matchDataSeasonIds[0];
				}
			}
			if ($matchDataSeasonId > 0) {
				$matchDataCompetitions = PlayerProfileStatsService::getSeasonCompetitionOptions(
					$this->_db, $playerId, $matchDataSeasonId, $matchDataScope
				);
				if ($matchDataComp !== '' && $matchDataCompetitions) {
					$validKeys = array();
					foreach ($matchDataCompetitions as $opt) {
						$validKeys[$opt['key']] = true;
					}
					if (!isset($validKeys[$matchDataComp])) {
						$matchDataComp = '';
					}
				}
				$matchDataByScope['gesamt'] = PlayerProfileStatsService::getSeasonMatchData(
					$this->_db, $playerId, $matchDataSeasonId, 'gesamt', $matchDataScope === 'gesamt' ? $matchDataComp : ''
				);
				$matchDataByScope['national'] = PlayerProfileStatsService::getSeasonMatchData(
					$this->_db, $playerId, $matchDataSeasonId, 'national', $matchDataScope === 'national' ? $matchDataComp : ''
				);
				$matchDataByScope['international'] = PlayerProfileStatsService::getSeasonMatchData(
					$this->_db, $playerId, $matchDataSeasonId, 'international', $matchDataScope === 'international' ? $matchDataComp : ''
				);
				$matchDataByScope['nationalteam'] = PlayerProfileStatsService::getSeasonMatchData(
					$this->_db, $playerId, $matchDataSeasonId, 'nationalteam', $matchDataScope === 'nationalteam' ? $matchDataComp : ''
				);
				$matchDataMatches = PlayerProfileStatsService::getSeasonMatchList(
					$this->_db, $playerId, $matchDataSeasonId, $matchDataScope, $matchDataComp, 20
				);
			}
			if (isset($profileSeasonStats['totals']) && is_array($profileSeasonStats['totals'])) {
				$profileSeasonStats['totals']['yellow_red'] = isset($player['player_season_yellow_red'])
					? (int) $player['player_season_yellow_red'] : 0;
			}
			if (isset($profileCareerStats['totals']) && is_array($profileCareerStats['totals'])) {
				$profileCareerStats['totals']['yellow_red'] = isset($player['player_total_yellow_red'])
					? (int) $player['player_total_yellow_red'] : 0;
			}
			$statsDetailSeasons = PlayerProfileStatsService::getDetailSeasonOptions($this->_db, $playerId);
			if ($statsDetailOpen) {
				$validSeasonIds = array(0);
				foreach ($statsDetailSeasons as $option) $validSeasonIds[] = (int) $option['id'];
				if (!in_array($statsDetailSeasonId, $validSeasonIds, true)) {
					$statsDetailSeasonId = $statsDetailSeasons ? (int) $statsDetailSeasons[0]['id'] : 0;
				}
				$statsDetailTeams = PlayerProfileStatsService::getDetailTeamOptions($this->_db, $playerId, $statsDetailSeasonId);
				$validTeamIds = array(0);
				foreach ($statsDetailTeams as $option) $validTeamIds[] = (int) $option['id'];
				if (!in_array($statsDetailTeamId, $validTeamIds, true)) $statsDetailTeamId = 0;
				$statsDetailCompetitions = PlayerProfileStatsService::getDetailCompetitionOptions($this->_db, $playerId, $statsDetailSeasonId, $statsDetailTeamId);
				$validComps = array(''); foreach ($statsDetailCompetitions as $option) $validComps[] = (string) $option['key'];
				if (!in_array($statsDetailCompetition, $validComps, true)) $statsDetailCompetition = '';
				$statsDetail = PlayerProfileStatsService::getDetailPayload($this->_db, $playerId, $statsDetailSeasonId, $statsDetailTeamId, $statsDetailCompetition);
			}
		}

		$halloffameEnabled = class_exists('HallOfFameService') && HallOfFameService::isEnabled();
		$hofAwardProfile = array('sections' => array(), 'has_awards' => false);
		$playerCeremonyAwards=[];
		if ($halloffameEnabled) {
			require_once __DIR__.'/../services/RmdCeremonyViews.class.php';
			$playerCeremonyAwards=RmdCeremonyViews::playerPlacements($this->_db,(int)$playerId);
			try {
				HallOfFameService::ensureSchema($this->_db);
				$hofAwardProfile = HallOfFameService::getPlayerAwardsGroupedForProfile($this->_db, $playerId);
			} catch (Exception $e) {
				$hofAwardProfile = array('sections' => array(), 'has_awards' => false);
			}
		}

		$injuryHistoryProfile = array(
			'has_items' => false,
			'timeline' => array(),
			'summary' => array(),
			'stats' => array(),
			'body_zones' => array('zones' => array(), 'assessment' => '', 'assessment_class' => ''),
			'health' => array(),
			'active_injury' => null,
		);
		if (class_exists('PlayerInjuryProfileService')) {
			try {
				$injuryHistoryProfile = PlayerInjuryProfileService::buildProfilePayload(
					$this->_websoccer, $this->_db, $playerId, $injuryHistory, $player
				);
			} catch (Exception $e) {
				$injuryHistoryProfile['has_items'] = count($injuryHistory) > 0;
			}
		}

		$transferHistoryProfile = array(
			'has_items' => false,
			'timeline' => array(),
			'summary' => array(),
			'career_path' => array(),
			'currency' => (string) $this->_websoccer->getConfig('game_currency'),
		);
		if (class_exists('PlayerTransferHistoryService')) {
			try {
				$transferHistoryProfile = PlayerTransferHistoryService::buildProfilePayload(
					$this->_websoccer, $this->_db, $this->_i18n, $playerId, $transfers, $loanHistory, $player
				);
			} catch (Exception $e) {
				$transferHistoryProfile['has_items'] = count($transfers) > 0 || count($loanHistory) > 0;
			}
		}

		$playerReputation = array('has_reputation' => false);
		if (class_exists('PlayerReputationService') && PlayerReputationService::isEnabled()) {
			try {
				PlayerReputationService::ensureSchema($this->_db);
				$playerReputation = PlayerReputationService::getProfilePayload($this->_db, $playerId,(int)($player['player_age']??0));
				if (empty($playerReputation['has_reputation'])) {
					$playerReputation = PlayerReputationService::refreshForPlayer($this->_db, $playerId);
					$playerReputation = PlayerReputationService::getProfilePayload($this->_db, $playerId,(int)($player['player_age']??0));
				}
			} catch (Exception $e) {
				// fail open
			}
		}

		$canDirectTransferOffer = false;
		$sellerIsAiClub = false;
		if (class_exists('DirectTransferOfferModel')) {
			$canDirectTransferOffer = DirectTransferOfferModel::canSendOfferToPlayer($this->_websoccer, $this->_db, $player);
		}
		if ($canDirectTransferOffer) {
			$sellerClubId = isset($player['effective_team_id']) ? (int) $player['effective_team_id'] : (int) ($player['team_id'] ?? 0);
			if ($sellerClubId > 0 && class_exists('AiTransferClubGuard')) {
				$sellerIsAiClub = AiTransferClubGuard::isComputerManagedClub($this->_db, $sellerClubId, $this->_websoccer);
			}
		}

		$playerValueContext = array('available' => false);
		if (class_exists('PlayerValueArchitectureService')) {
			try {
				$playerValueContext = PlayerValueArchitectureService::getProfilePayload($this->_db, $playerId);
			} catch (Exception $e) {
				$playerValueContext = array('available' => false);
			}
		}

		$profileSquadNumber = array('number' => 0, 'history' => array());
		$numberTeamId = isset($player['effective_team_id']) ? (int) $player['effective_team_id'] : (int) ($player['team_id'] ?? 0);
		if ($numberTeamId > 0 && class_exists('SquadNumberService')) {
			try { $profileSquadNumber = SquadNumberService::getPlayerNumberPayload($this->_db, $numberTeamId, $playerId); } catch (Throwable $e) {}
		}
		$pictureUploadClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$canUploadMissingPlayerPicture = trim((string) ($player['player_picture'] ?? '')) === ''
			&& $pictureUploadClubId > 0
			&& $pictureUploadClubId === (int) ($player['team_id'] ?? 0);

		$playerClubLegacy = class_exists('PlayerClubLegacyService')
			? PlayerClubLegacyService::getPlayerProfile($this->_db, $playerId, (int)($player['team_id'] ?? 0))
			: array('ready'=>false,'current'=>null,'clubs'=>array());

		$profilePayload = array(
			"player" => $player,
			"playerClubLegacy" => $playerClubLegacy,
			"can_direct_transfer_offer" => $canDirectTransferOffer,
			"seller_is_ai_club" => $sellerIsAiClub,
			"player_reputation" => $playerReputation,
			"player_value_context" => $playerValueContext,
			"profileSquadNumber" => $profileSquadNumber,
			"pp_team_logo" => $ppTeamLogo,
			"can_upload_missing_player_picture" => $canUploadMissingPlayerPicture,
			"grades" => $grades,
			"profileNextMatch" => $profileNextMatch,
			"profileAttributeSummary" => $profileAttributeSummary,
			"completedtransfers" => $transfers,
			"loanHistory" => $loanHistory,
			"activeLoan" => $activeLoan,
			"transferHistoryProfile" => $transferHistoryProfile,
			"injuryHistory" => $injuryHistory,
			"injuryHistoryProfile" => $injuryHistoryProfile,
			"hofAwardProfile" => $hofAwardProfile,
			"profileAwards" => $playerCeremonyAwards,
			"halloffame_enabled" => $halloffameEnabled,
			"mvChart" => $mvChart,
			"profileSeasonStats" => $profileSeasonStats,
			"profileCareerStats" => $profileCareerStats,
			"profileStatsIsGk" => $profileStatsIsGk,
			"playerStatsIconBase" => $playerStatsIconBase,
			"playerStatsLeagueUploadBase" => $playerStatsLeagueUploadBase,
			"matchDataSeasonId" => $matchDataSeasonId,
			"matchDataSeasonIds" => $matchDataSeasonIds,
			"matchDataScope" => $matchDataScope,
			"matchDataComp" => $matchDataComp,
			"matchDataCompetitions" => $matchDataCompetitions,
			"matchDataMatches" => $matchDataMatches,
			"matchDataByScope" => $matchDataByScope
			,"statsDetailOpen" => $statsDetailOpen
			,"statsDetailSeasonId" => $statsDetailSeasonId
			,"statsDetailTeamId" => $statsDetailTeamId
			,"statsDetailCompetition" => $statsDetailCompetition
			,"statsDetailSeasons" => $statsDetailSeasons
			,"statsDetailTeams" => $statsDetailTeams
			,"statsDetailCompetitions" => $statsDetailCompetitions
			,"statsDetail" => $statsDetail
			,"statsDetailDefaultSeasonId" => $matchDataSeasonId
		);

        $profilePayload = PlayerProfilePolicyService::prepare($this->_websoccer,$this->_db,$profilePayload);
        $profilePayload['related_media_articles'] = MediaCenterDataService::getProfileArticles($this->_db, 'player', $playerId);
        return $profilePayload;
	}

	private function _getGrades($playerId) {
		$grades = array();

		$fromTable = "spiel_berechnung AS S INNER JOIN spiel AS M ON M.id = S.spiel_id";

		$columns = "S.note AS grade";

		$whereCondition = "S.spieler_id = %d AND S.minuten_gespielt > 0 AND S.note > 0 ORDER BY M.datum DESC, M.id DESC, S.id DESC";
		$parameters = $playerId;

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters, 10);
		while ($grade = $result->fetch_array()) {
			$grades[] = $grade["grade"];
		}

		$grades = array_reverse($grades);

		return $grades;
	}

}

?>
