<?php

class ManagerWorldModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$viewerId = 0;
		$user = $this->_websoccer->getUser();
		if ($user && $user->id !== null) {
			$viewerId = (int) $user->id;
		}

		$profileUserId = (int) $this->_websoccer->getRequestParameter('userid');
		if ($profileUserId < 1) {
			$profileUserId = $viewerId;
		}

		$enabled = class_exists('ManagerActivityService') && ManagerActivityService::isEnabled();
		$weekly = array();
		$recent = array();
		$rankingUsers = array();
		$paginator = null;
		$legacyProfile = array();
		$myRank = null;
		$hofUsers = array();
		$seasonAwards = array();
		$seasonAwardSeasons = array();
		$selectedAwardSeasonId = (int) $this->_websoccer->getRequestParameter('award_season');
		$compareData = null;
		$compareUserA = 0;
		$compareUserB = 0;
		$compareSearchResults = array();
		$compareError = '';
		$dynasties = null;
		$dynastyProfileUserId = 0;
		$referralDashboard = null;
		$referralEnabled = class_exists('ManagerReferralService') && ManagerReferralService::isEnabled();
		$missionsDashboard = null;
		$missionsEnabled = class_exists('ManagerMissionService') && ManagerMissionService::isEnabled();
		$needsMainClub = false;
		$mainClubChoices = array();
		$legacyClubProfile = array();
		$loyaltyProfile = array();
		$profileLoyalty = array();
		$managerReputation = array();
		$communityOverview = array();

		if ($viewerId > 0 && $enabled && class_exists('ManagerActivityService')) {
			ManagerActivityService::recordDailyLogin($this->_websoccer, $this->_db, $viewerId);
			$weekly = ManagerActivityService::getWeeklySummary($this->_db, $viewerId);
			$recent = ManagerActivityService::getRecentEvents($this->_db, $viewerId, 15);
		}

		if ($enabled && class_exists('ManagerLegacyService')) {
			$legacyProfile = ManagerLegacyService::getProfile($this->_websoccer, $this->_db, $this->_i18n, $profileUserId);
			if ($viewerId > 0) {
				$myLegacy = ManagerLegacyService::getProfile($this->_websoccer, $this->_db, $this->_i18n, $viewerId);
				$myRank = self::_findUserRank($this->_db, $viewerId, (int) ($myLegacy['legacy_points'] ?? 0));
			}
		}

		$tab = trim((string) $this->_websoccer->getRequestParameter('mw_tab'));
		if ($tab === '') {
			$tab = 'legacy';
		}
		if (!in_array($tab, array('activity', 'community', 'ranking', 'legacy', 'hof', 'awards', 'compare', 'dynasties', 'referral', 'missions'), true)) {
			$tab = 'legacy';
		}

		if ($viewerId > 0 && class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled()) {
			$needsMainClub = ManagerMainClubService::needsSelection($this->_db, $viewerId);
			$mainClubChoices = ManagerMainClubService::getSelectableClubs($this->_db, $viewerId);
			$legacyClubProfile = ManagerMainClubService::getLegacyClubProfile($this->_db, $viewerId);
		}

		$missionCat = trim((string) $this->_websoccer->getRequestParameter('mw_mcat'));
		$allowedMissionCats = array(
			'featured', 'activity', 'development', 'performance', 'event', 'weekly', 'season', 'permanent', 'all',
		);
		if (!in_array($missionCat, $allowedMissionCats, true)) {
			$missionCat = 'featured';
		}

		if ($tab === 'missions' && $missionsEnabled && $viewerId > 0) {
			$missionsDashboard = ManagerMissionService::getDashboard(
				$this->_websoccer,
				$this->_db,
				$this->_i18n,
				$viewerId
			);
		}
		if ($viewerId > 0 && class_exists('ManagerLoyaltyService') && ManagerLoyaltyService::isEnabled()) {
			$loyaltyProfile = ManagerLoyaltyService::getProfile($this->_db, $this->_i18n, $viewerId);
		}
		if ($profileUserId > 0 && class_exists('ManagerLoyaltyService') && ManagerLoyaltyService::isEnabled()) {
			$profileLoyalty = ($profileUserId === $viewerId)
				? $loyaltyProfile
				: ManagerLoyaltyService::getProfile($this->_db, $this->_i18n, $profileUserId);
		}
		if ($profileUserId > 0 && class_exists('ManagerReputationService')) {
			$managerReputation = ManagerReputationService::build(
				$this->_db,
				$profileUserId,
				$legacyProfile,
				$profileLoyalty
			);
		}
		if ($tab === 'community' && class_exists('ManagerCommunityService')) {
			$communityOverview = ManagerCommunityService::buildOverview(
				$this->_websoccer,
				$this->_db,
				$this->_i18n
			);
		}

		if ($tab === 'referral' && $referralEnabled && $viewerId > 0) {
			$referralDashboard = ManagerReferralService::getDashboardForUser(
				$this->_websoccer,
				$this->_db,
				$this->_i18n,
				$viewerId
			);
		}

		if ($tab === 'dynasties' && $enabled && class_exists('ManagerDynastyService')) {
			$dynastyProfileUserId = (int) $this->_websoccer->getRequestParameter('userid');
			if ($dynastyProfileUserId < 1) {
				$dynastyProfileUserId = $profileUserId > 0 ? $profileUserId : $viewerId;
			}
			if ($dynastyProfileUserId > 0) {
				$dynasties = ManagerDynastyService::getDynastiesForUser(
					$this->_websoccer,
					$this->_db,
					$this->_i18n,
					$dynastyProfileUserId
				);
			}
		}

		if ($tab === 'compare' && $enabled && class_exists('ManagerCompareService')) {
			$compareUserA = (int) $this->_websoccer->getRequestParameter('user_a');
			$compareUserB = (int) $this->_websoccer->getRequestParameter('user_b');
			if ($compareUserA < 1) {
				$compareUserA = $viewerId;
			}
			$nickSearch = trim((string) $this->_websoccer->getRequestParameter('compare_nick'));
			if ($nickSearch !== '' && $compareUserB < 1) {
				$found = ManagerCompareService::findUserIdByNick($this->_db, $nickSearch);
				if ($found > 0) {
					$compareUserB = $found;
				} else {
					$compareSearchResults = ManagerCompareService::searchManagersByNick($this->_db, $nickSearch, 15);
					if (count($compareSearchResults) === 0) {
						$compareError = 'nick_not_found';
					}
				}
			}
			if ($compareUserA > 0 && $compareUserB > 0) {
				$compareData = ManagerCompareService::buildComparison(
					$this->_websoccer,
					$this->_db,
					$this->_i18n,
					$compareUserA,
					$compareUserB
				);
				if ($compareData && !empty($compareData['error'])) {
					$compareError = (string) $compareData['error'];
					$compareData = null;
				}
			}
		}

		if ($tab === 'awards' && $enabled && class_exists('ManagerSeasonAwardService')) {
			$seasonAwardSeasons = ManagerSeasonAwardService::getSeasonsWithAwards($this->_db, 16);
			if ($selectedAwardSeasonId < 1 && count($seasonAwardSeasons) > 0) {
				$selectedAwardSeasonId = (int) $seasonAwardSeasons[0]['id'];
			}
			if ($selectedAwardSeasonId > 0) {
				$seasonAwards = ManagerSeasonAwardService::getAwardsForSeason(
					$this->_db,
					$this->_i18n,
					$selectedAwardSeasonId
				);
			}
		}

		if ($tab === 'hof' && $enabled && class_exists('ManagerLegacyService')) {
			$hofUsers = ManagerLegacyService::getHallOfFameManagers($this->_websoccer, $this->_db, $this->_i18n, 50);
		}

		if ($tab === 'ranking' && $enabled && class_exists('ManagerLegacyService')) {
			$count = ManagerLegacyService::countRankedUsers($this->_db);
			$eps = (int) getConfig('entries_per_page', 20);
			if ($eps < 5) {
				$eps = 20;
			}
			$paginator = new Paginator($count, $eps, $this->_websoccer);
			$rankingUsers = ManagerLegacyService::getWorldRanking(
				$this->_websoccer,
				$this->_db,
				$this->_i18n,
				$paginator->getFirstIndex(),
				$eps
			);
		}

		return array(
			'mw_enabled' => $enabled,
			'mw_tab' => $tab,
			'mw_weekly' => $weekly,
			'mw_recent' => $recent,
			'mw_ranking_users' => $rankingUsers,
			'mw_paginator' => $paginator,
			'mw_legacy' => $legacyProfile,
			'mw_profile_user_id' => $profileUserId,
			'mw_viewer_id' => $viewerId,
			'mw_my_rank' => $myRank,
			'mw_is_own_profile' => ($profileUserId === $viewerId),
			'mw_hof_users' => $hofUsers,
			'mw_season_awards' => $seasonAwards,
			'mw_award_seasons' => $seasonAwardSeasons,
			'mw_award_season_id' => $selectedAwardSeasonId,
			'mw_profile_awards' => ($enabled && class_exists('ManagerSeasonAwardService') && $profileUserId > 0)
				? ManagerSeasonAwardService::getUserAwards($this->_db, $this->_i18n, $profileUserId, 20) : array(),
			'mw_trophies' => ($enabled && class_exists('ManagerAchievementService') && $profileUserId > 0)
				? ManagerAchievementService::syncAndGetCabinet($this->_websoccer, $this->_db, $this->_i18n, $profileUserId, $legacyProfile) : array(),
			'mw_compare' => $compareData,
			'mw_compare_user_a' => $compareUserA,
			'mw_compare_user_b' => $compareUserB,
			'mw_compare_search' => $compareSearchResults,
			'mw_compare_error' => $compareError,
			'mw_dynasties' => $dynasties,
			'mw_dynasty_user_id' => $dynastyProfileUserId,
			'mw_referral_enabled' => $referralEnabled,
			'mw_referral' => $referralDashboard,
			'mw_missions_enabled' => $missionsEnabled,
			'mw_missions' => $missionsDashboard,
			'mw_mission_cat' => $missionCat,
			'mw_needs_main_club' => $needsMainClub,
			'mw_main_club_choices' => $mainClubChoices,
			'mw_legacy_club' => $legacyClubProfile,
			'mw_loyalty' => $loyaltyProfile,
			'mw_profile_loyalty' => $profileLoyalty,
			'mw_reputation' => $managerReputation,
			'mw_community' => $communityOverview,
		);
	}

	private static function _findUserRank(DbConnection $db, $userId, $legacyPoints) {
		if ($legacyPoints < 1 || !class_exists('ManagerLegacyService')) {
			return null;
		}
		ManagerLegacyService::ensureSchema($db);
		$res = $db->querySelect(
			'COUNT(*) + 1 AS r',
			'manager_legacy',
			'legacy_points > %d OR (legacy_points = %d AND user_id < %d)',
			array((int) $legacyPoints, (int) $legacyPoints, (int) $userId)
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['r'] ?? 0) : null;
	}
}
