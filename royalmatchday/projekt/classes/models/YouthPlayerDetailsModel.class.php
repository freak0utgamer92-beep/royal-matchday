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
 * Jugendspielerprofil — gleiche Datenstruktur wie PlayerDetailsWithDependenciesModel.
 */
class YouthPlayerDetailsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled");
	}

	public function getTemplateParameters() {
		$playerId = (int) $this->_websoccer->getRequestParameter("id");
		if ($playerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$youthRaw = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $playerId);
		if (!empty($youthRaw['team_id']) && !LeagueVisibilityService::canUserSeeClub($this->_db,(int)$youthRaw['team_id'],$this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		YouthPlayersDataService::hydrateYouthRowForProfileDisplay($this->_websoccer, $this->_db, $youthRaw);
		$mainPos = YouthPlayersDataService::mainPositionForYouthPromotion($youthRaw);

		if (class_exists('PlayerAttributeDefinitionService')) {
			$paRow = array('position_main' => (string) $mainPos);
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = 'pa_' . $pai;
				$paRow[$pk] = isset($youthRaw[$pk]) ? $youthRaw[$pk] : 50;
			}
			$youthRaw['player_attribute_rows'] = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($paRow);
		} else {
			$youthRaw['player_attribute_rows'] = array();
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureYouthplayerSchema($this->_db);
			$gaRow = array_merge($youthRaw, array('position_main' => $mainPos));
			$youthRaw['player_global_attribute_categories'] = PlayerGlobalAttributeService::getCategoryRowsForPlayer(
				$gaRow,
				$youthRaw['player_attribute_rows']
			);
		} else {
			$youthRaw['player_global_attribute_categories'] = array();
		}

		$teamId = isset($youthRaw['team_id']) ? (int) $youthRaw['team_id'] : 0;
		$ppTeamLogo = '';
		$ppTeamName = '';
		if ($teamId > 0) {
			$tr = $this->_db->querySelect('name, bild', 'verein', 'id = %d', $teamId, 1);
			if ($tr && ($row = $tr->fetch_array())) {
				$ppTeamName = isset($row['name']) ? (string) $row['name'] : '';
				$ppTeamLogo = isset($row['bild']) ? (string) $row['bild'] : '';
			}
			if ($tr) {
				$tr->free();
			}
		}

		$yppNationalityFilename = '';
		if (class_exists('PlayersDataService') && !empty($youthRaw['nation'])) {
			$yppNationalityFilename = PlayersDataService::getFlagFilename($youthRaw['nation']);
		}

		$yppPositionSlug = 'striker';
		if (class_exists('PlayersDataService')) {
			$fineMain = trim((string) ($youthRaw['position_main'] ?? ''));
			if ($fineMain === '') {
				$fineMain = $mainPos;
			}
			$group = YouthPlayersDataService::youthCoarsePositionGroupFromMain($fineMain);
			$yppPositionSlug = PlayersDataService::_convertPosition($group);
		}

		$userClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$yppIsOwnPlayer = ($userClubId > 0 && $userClubId === $teamId);
		$youthPromotionPathway = YouthPathwayService::getClubPathway($this->_db, $teamId);
		$youthPromotionDestinations = array(
			array('key' => 'first', 'label' => 'Profikader', 'hint' => 'Der Spieler erhält einen Profivertrag und wechselt direkt in die erste Mannschaft.'),
		);
		if ($yppIsOwnPlayer) {
			if (!empty($youthPromotionPathway['has_reserve'])) {
				$youthPromotionDestinations[] = array(
					'key' => 'reserve',
					'label' => 'Reserve (optional)',
					'hint' => 'Der Spieler erhält ebenfalls einen Profivertrag, sammelt aber zunächst Spielpraxis in der Reserve.',
				);
			}
		}
		$transferFee = isset($youthRaw['transfer_fee']) ? (int) $youthRaw['transfer_fee'] : 0;
		$yppCanBuy = $transferFee > 0 && $userClubId > 0 && $userClubId !== $teamId;
		$yppCanTransferOffer = class_exists('YouthDirectTransferOfferModel')
			&& YouthDirectTransferOfferModel::canSendOfferToYouthPlayer($this->_websoccer, $this->_db, $this->_i18n, $playerId, $youthRaw);

		$strengthVal = isset($youthRaw['strength']) ? (int) $youthRaw['strength'] : 0;
		$yppSalarySeason = $strengthVal * (int) getConfig('youth_salary_per_strength');
		$yppMarketValue = isset($youthRaw['marketvalue']) ? (int) $youthRaw['marketvalue'] : 0;
		if ($yppMarketValue < 1) {
			$yppMarketValue = YouthPlayersDataService::resolveYouthDisplayMarketValue($youthRaw);
		} else {
			$yppMarketValue = YouthPlayersDataService::roundMarketValueForDisplay($yppMarketValue);
		}

		$player = YouthPlayerProfileAdapter::toProfilePlayer($youthRaw, array(
			'team_name' => $ppTeamName,
			'team_logo' => $ppTeamLogo,
			'nationality_filename' => $yppNationalityFilename,
			'salary_season' => $yppSalarySeason,
			'marketvalue' => $yppMarketValue,
			'position_slug' => $yppPositionSlug,
		));

		$player['position_ratings']=PlayerRatingService::positionRatings($this->_db,true,(int)$playerId);
		if (class_exists('LanguagesDataService')) {
			try {
				LanguagesDataService::attachProfileLanguageDisplay($this->_db, $player);
			} catch (Exception $e) {
				// fail open
			}
		}

		$profileAttributeSummary = array('strongest' => array(), 'weakest' => array(), 'categories' => array());
		$profileAttributeValues = array();
		if (!empty($player['player_global_attribute_categories']) && is_array($player['player_global_attribute_categories'])) {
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
		}
		if (count($profileAttributeValues)) {
			usort($profileAttributeValues, function ($a, $b) { return $b['value'] - $a['value']; });
			$profileAttributeSummary['strongest'] = $profileAttributeValues[0];
			$profileAttributeSummary['weakest'] = $profileAttributeValues[count($profileAttributeValues) - 1];
		}

		$injuryHistory = array();
		if (class_exists('InjuriesDataService')) {
			try {
				$injuryHistory = InjuriesDataService::getHistoryByYouthPlayer($this->_db, $playerId, 100);
			} catch (Exception $e) {
				$injuryHistory = array();
			}
		}

		$youthTransfers = array();
		if (class_exists('YouthTransfersDataService')) {
			try {
				$youthTransfers = YouthTransfersDataService::getTransfersForYouthPlayer($this->_websoccer, $this->_db, $playerId, 50);
			} catch (Exception $e) {
				$youthTransfers = array();
			}
		}

		$youthDevLogs = array();
		if (class_exists('YouthDevelopmentService')) {
			try {
				$youthDevLogs = YouthDevelopmentService::getRecentLogs($this->_db, $playerId, 5);
			} catch (Exception $e) {
				$youthDevLogs = array();
			}
		}

		$grades = array();
		$gr = $this->_db->querySelect(
			'MP.grade AS grade',
			'youthmatch_player AS MP INNER JOIN youthmatch AS M ON M.id = MP.match_id',
			'MP.player_id = %d AND MP.minutes_played > 0 AND M.simulated = \'1\' ORDER BY MP.match_id DESC',
			$playerId,
			10
		);
		while ($grade = $gr->fetch_array()) {
			$grades[] = $grade['grade'];
		}
		$gr->free();
		$grades = array_reverse($grades);

		$mvChart = array('has_data' => false);

		$emptyTotals = class_exists('YouthProfileStatsService')
			? YouthProfileStatsService::getEmptyTotals()
			: array();
		$profileSeasonStats = array('rows' => array(), 'totals' => $emptyTotals);
		$profileCareerStats = array('rows' => array(), 'totals' => $emptyTotals);
		$profileStatsIsGk = false;
		$matchDataSeasonId = 0;
		$matchDataSeasonIds = array();
		$matchDataScope = (string) $this->_websoccer->getRequestParameter('md_scope');
		if (!in_array($matchDataScope, array('gesamt', 'national', 'international', 'nationalteam'), true)) {
			$matchDataScope = 'gesamt';
		}
		$matchDataComp = '';
		$matchDataCompetitions = array();
		$matchDataMatches = array();
		$matchDataByScope = array(
			'gesamt' => array(),
			'national' => array(),
			'international' => array(),
			'nationalteam' => array(),
		);
		$playerStatsIconBase = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/img/player-stats/';
		$playerStatsLeagueUploadBase = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/league/';

		if (class_exists('YouthProfileStatsService')) {
			$profileStatsIsGk = YouthProfileStatsService::isGoalkeeperRow($youthRaw);
			$profileSeasonStats = YouthProfileStatsService::getCompetitionStats($this->_db, $playerId, true);
			$profileCareerStats = YouthProfileStatsService::getCompetitionStats($this->_db, $playerId, false);
			$matchDataSeasonIds = YouthProfileStatsService::getAvailableSeasonIds($this->_db, $playerId);
			$requestedSeason = (int) $this->_websoccer->getRequestParameter('md_season');
			if ($requestedSeason > 0 && in_array($requestedSeason, $matchDataSeasonIds, true)) {
				$matchDataSeasonId = $requestedSeason;
			} elseif (count($matchDataSeasonIds)) {
				$matchDataSeasonId = (int) $matchDataSeasonIds[0];
			} else {
				$matchDataSeasonId = YouthProfileStatsService::getCurrentSeasonId($this->_db);
			}
			if ($matchDataSeasonId > 0) {
				$matchDataCompetitions = YouthProfileStatsService::getSeasonCompetitionOptions(
					$this->_db, $playerId, $matchDataSeasonId, $matchDataScope
				);
                $requestedCompetition=(string)$this->_websoccer->getRequestParameter('md_comp');
                if (in_array($requestedCompetition,array_column($matchDataCompetitions,'key'),true)) {
                    $matchDataComp=$requestedCompetition;
                }
				$matchDataByScope['gesamt'] = YouthProfileStatsService::getSeasonMatchData(
                    $this->_db, $playerId, $matchDataSeasonId, 'gesamt', $matchDataComp
                );
				$matchDataMatches = YouthProfileStatsService::getSeasonMatchList(
					$this->_db, $playerId, $matchDataSeasonId, 'gesamt', $matchDataComp, 20
				);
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
				$injuryHistoryProfile = PlayerInjuryProfileService::buildYouthProfilePayload(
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
		if (class_exists('YouthTransferHistoryService')) {
			try {
				$transferHistoryProfile = YouthTransferHistoryService::buildProfilePayload(
					$this->_websoccer,
					$this->_db,
					$this->_i18n,
					$playerId,
					$youthTransfers,
					$player
				);
			} catch (Exception $e) {
				$transferHistoryProfile['has_items'] = count($youthTransfers) > 0;
			}
		}

		$playerReputation = array('has_reputation' => false);
		if (class_exists('VeteranUiService')) {
			try {
				$playerReputation = VeteranUiService::getYouthProfilePayload($this->_db, $youthRaw);
			} catch (Exception $e) {
				// fail open
			}
		}

		$visibility=PlayerProfilePolicyService::load($this->_db);
		$audience=PlayerProfilePolicyService::context($this->_websoccer,$this->_db,$player);
		$payload=array(
			'youth_promotion_main_options' => YouthPlayersDataService::mainPositionOptionsForYouthPromotion($youthRaw),
			'youth_promotion_default_main' => $mainPos,
			'youth_promotion_pathway' => $youthPromotionPathway,
			'youth_promotion_destinations' => $youthPromotionDestinations,
			'player' => $player,
			'player_reputation' => $playerReputation,
			'youth_raw' => $youthRaw,
			'profile_page' => 'youthplayer',
			'profile_is_youth' => true,
			'pp_team_logo' => $ppTeamLogo,
			'pp_team_name' => $ppTeamName,
			'ypp_team_logo' => $ppTeamLogo,
			'ypp_team_name' => $ppTeamName,
			'ypp_nationality_filename' => $yppNationalityFilename,
			'ypp_position_slug' => $yppPositionSlug,
			'ypp_can_buy' => $yppCanBuy,
			'ypp_can_transfer_offer' => $yppCanTransferOffer,
			'ypp_is_own_player' => $yppIsOwnPlayer,
			'ypp_salary_season' => $yppSalarySeason,
			'ypp_marketvalue' => $yppMarketValue,
			'grades' => $grades,
			'injuryHistory' => $injuryHistory,
			'injuryHistoryProfile' => $injuryHistoryProfile,
			'youthTransfers' => $youthTransfers,
			'transferHistoryProfile' => $transferHistoryProfile,
			'youthDevLogs' => $youthDevLogs,
			'mvChart' => $mvChart,
			'hofAwardProfile' => array('sections' => array(), 'has_awards' => false),
			'halloffame_enabled' => false,
			'profileSeasonStats' => $profileSeasonStats,
			'profileCareerStats' => $profileCareerStats,
			'profileStatsIsGk' => $profileStatsIsGk,
			'profileAttributeSummary' => $profileAttributeSummary,
			'profileNextMatch' => array(),
			'profileSquadNumber' => array(),
			'playerStatsIconBase' => $playerStatsIconBase,
			'playerStatsLeagueUploadBase' => $playerStatsLeagueUploadBase,
			'matchDataSeasonId' => $matchDataSeasonId,
			'matchDataSeasonIds' => $matchDataSeasonIds,
			'matchDataScope' => $matchDataScope,
			'matchDataComp' => $matchDataComp,
			'matchDataCompetitions' => $matchDataCompetitions,
			'matchDataMatches' => $matchDataMatches,
			'matchDataByScope' => $matchDataByScope,
		);
		$profile=PlayerProfilePolicyService::prepare($this->_websoccer,$this->_db,$payload,$visibility,$audience);
		return $profile + [
			'profile_page'=>'youthplayer',
			'profile_is_youth'=>true,
			'ypp_is_own_player'=>$yppIsOwnPlayer && $profile['profile']['own'],
			'ypp_can_transfer_offer'=>$yppCanTransferOffer && $profile['profileAccess']['transfer'],
		];
	}
}

?>
