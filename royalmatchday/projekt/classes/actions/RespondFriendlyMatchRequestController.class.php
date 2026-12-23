<?php

class RespondFriendlyMatchRequestController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('friendly_matches_enabled')) {
			return null;
		}
		FriendlyMatchRequestService::ensureSchema($this->_db);
		FriendlyMatchRequestService::cleanupExpiredWithNotifications($this->_websoccer, $this->_db);

		$requestId = (int) ($parameters['id'] ?? 0);
		$response = strtolower(trim((string) ($parameters['response'] ?? '')));
		if ($requestId < 1 || !in_array($response, array('accept', 'decline'), true)) {
			throw new Exception(getMessage('friendlymatch_err_invalid_request'));
		}

		$user = $this->_websoccer->getUser();
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
		$clubBaseId = (int) $linked['professional_club_id'];
		$scope = strtolower(trim((string) ($parameters['scope'] ?? '')));
		if ($scope === '') {
			$scope = strtolower(trim((string) $this->_websoccer->getRequestParameter('scope')));
		}
		if ($scope !== 'national') {
			$scope = 'club';
		}
		$requestedNtType = strtolower(trim((string) ($parameters['nt_team_type'] ?? $this->_websoccer->getRequestParameter('nt_team_type'))));
		if ($requestedNtType !== 'u19') {
			$requestedNtType = 'first';
		}
		$nationalTeamId = class_exists('NationalteamsDataService')
			? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $requestedNtType)
			: 0;
		$nationalTeamIdFirst = class_exists('NationalteamsDataService')
			? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'first')
			: 0;
		$nationalTeamIdU19 = class_exists('NationalteamsDataService')
			? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'u19')
			: 0;
		$baseClubId = ($scope === 'national' && $nationalTeamId > 0) ? $nationalTeamId : $clubBaseId;
		$allowedBaseClubIds = array($clubBaseId);
		if ($nationalTeamIdFirst > 0) $allowedBaseClubIds[] = $nationalTeamIdFirst;
		if ($nationalTeamIdU19 > 0) $allowedBaseClubIds[] = $nationalTeamIdU19;

		$request = FriendlyMatchRequestService::getRequestById($this->_db, $requestId);
		if (!$request || $request['status'] !== 'pending') {
			throw new Exception(getMessage('friendlymatch_err_request_not_found'));
		}
		if (class_exists('LeagueVisibilityService')
			&& (LeagueVisibilityService::isHiddenClub($this->_db, (int) $request['host_base_club_id'])
				|| ((int) ($request['guest_base_club_id'] ?? 0) > 0 && LeagueVisibilityService::isHiddenClub($this->_db, (int) $request['guest_base_club_id'])))
		) {
			throw new Exception(getMessage('friendlymatch_err_request_not_found'));
		}

		$isOpen = ($request['mode'] === 'open');
		if (!$isOpen && !in_array((int) $request['guest_base_club_id'], $allowedBaseClubIds, true)) {
			throw new Exception(getMessage('friendlymatch_err_not_allowed'));
		}
		if ($isOpen && in_array((int) $request['host_base_club_id'], $allowedBaseClubIds, true)) {
			throw new Exception(getMessage('friendlymatch_err_not_allowed'));
		}

		if ($response === 'decline') {
			if ($isOpen) {
				throw new Exception(getMessage('friendlymatch_err_open_decline_not_supported'));
			}
			$nowTs = (int) getNowAsTimestamp();
			$sql = "UPDATE friendly_match_request
				SET status = 'declined', responded_by_user_id = " . (int) $user->id . ", response_ts = " . $nowTs . "
				WHERE id = " . (int) $requestId . " AND status = 'pending'";
			$this->_db->connection->query($sql);
			if ((int) $this->_db->connection->affected_rows < 1) {
				throw new Exception(getMessage('friendlymatch_err_request_not_found'));
			}
			if (class_exists('NotificationsDataService') && class_exists('TeamsDataService')) {
				$hostEffectiveClubId = (int) ($request['host_effective_club_id'] ?? 0);
				$hostUserId = FriendlyMatchRequestService::getUserIdByClubId($this->_db, $hostEffectiveClubId);
				if ($hostUserId > 0) {
					$guestTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $baseClubId);
					$guestName = isset($guestTeam['team_name']) ? (string) $guestTeam['team_name'] : '';
					$teamType = (string) ($request['team_type'] ?? 'first');
					$isNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $request['host_effective_club_id'])
						|| FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $baseClubId);
					if ($teamType === 'reserve') $teamTypeLabel = getMessage('friendlymatch_team_reserve');
					elseif ($teamType === 'u19') $teamTypeLabel = getMessage('friendlymatch_team_national_u19');
					else $teamTypeLabel = $isNational ? getMessage('friendlymatch_team_national_a') : getMessage('friendlymatch_team_first');
					$dateTs = (int) ($request['match_ts'] ?? 0);
					$dateLabel = getFormattedDate($dateTs);
					$timeLabel = date(getConfig('time_format'), $dateTs);
					$hostIsNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, $hostEffectiveClubId);
					$hostNtType = ($teamType === 'u19') ? 'u19' : 'first';
					NotificationsDataService::createNotification(
						$this->_websoccer,
						$this->_db,
						$hostUserId,
						'friendlymatch_decline_notification',
						array('club' => $guestName, 'date' => $dateLabel, 'time' => $timeLabel, 'teamType' => $teamTypeLabel),
						'friendlymatch_decline',
						'friendly-matches',
						'tab=my&scope=' . ($hostIsNational ? 'national&nt_team_type=' . $hostNtType : 'club'),
						$hostIsNational ? null : $hostEffectiveClubId
					);
				}
			}
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('friendlymatch_decline_success'), ''));
			return 'friendly-matches';
		}

		$teamType = (string) $request['team_type'];
		$guest = FriendlyMatchRequestService::resolveTeamTypeForClub($this->_db, $baseClubId, $teamType);
		FriendlyMatchRequestService::assertSameFriendlyDomain(
			$this->_db,
			(int) $request['host_effective_club_id'],
			(int) $guest['effective_club_id']
		);
		FriendlyMatchRequestService::assertFriendlyCreationAllowed($this->_db, (int) $request['host_effective_club_id'], (int) $request['match_ts'], $requestId);
		FriendlyMatchRequestService::assertFriendlyCreationAllowed($this->_db, (int) $guest['effective_club_id'], (int) $request['match_ts'], $requestId);
		if (class_exists('NationalteamFriendlyLimitService')) {
			NationalteamFriendlyLimitService::assertWithinDailyLimit($this->_db, (int) $request['host_effective_club_id'], (int) $request['match_ts']);
			NationalteamFriendlyLimitService::assertWithinDailyLimit($this->_db, (int) $guest['effective_club_id'], (int) $request['match_ts']);
		}

		$nowTs = (int) getNowAsTimestamp();
		$sql = "UPDATE friendly_match_request
			SET status = 'accepted',
				guest_base_club_id = " . (int) $guest['base_club_id'] . ",
				guest_effective_club_id = " . (int) $guest['effective_club_id'] . ",
				responded_by_user_id = " . (int) $user->id . ",
				response_ts = " . $nowTs . "
			WHERE id = " . (int) $requestId . " AND status = 'pending'";
		$this->_db->connection->query($sql);
		if ((int) $this->_db->connection->affected_rows < 1) {
			throw new Exception(getMessage('friendlymatch_err_request_not_found'));
		}

		$request = FriendlyMatchRequestService::getRequestById($this->_db, $requestId);
		FriendlyMatchRequestService::createFriendlyMatch($this->_db, $request);
		if (class_exists('NotificationsDataService') && class_exists('TeamsDataService')) {
			$hostEffectiveClubId = (int) ($request['host_effective_club_id'] ?? 0);
			$hostUserId = FriendlyMatchRequestService::getUserIdByClubId($this->_db, $hostEffectiveClubId);
			if ($hostUserId > 0) {
				$guestTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $guest['effective_club_id']);
				$guestName = isset($guestTeam['team_name']) ? (string) $guestTeam['team_name'] : '';
				$teamType = (string) ($request['team_type'] ?? 'first');
				$isNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $request['host_effective_club_id'])
					|| FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $guest['effective_club_id']);
				if ($teamType === 'reserve') $teamTypeLabel = getMessage('friendlymatch_team_reserve');
				elseif ($teamType === 'u19') $teamTypeLabel = getMessage('friendlymatch_team_national_u19');
				else $teamTypeLabel = $isNational ? getMessage('friendlymatch_team_national_a') : getMessage('friendlymatch_team_first');
				$dateTs = (int) ($request['match_ts'] ?? 0);
				$dateLabel = getFormattedDate($dateTs);
				$timeLabel = date(getConfig('time_format'), $dateTs);
				$hostIsNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, $hostEffectiveClubId);
				$hostNtType = ($teamType === 'u19') ? 'u19' : 'first';
				NotificationsDataService::createNotification(
					$this->_websoccer,
					$this->_db,
					$hostUserId,
					'friendlymatch_accept_notification',
					array('club' => $guestName, 'date' => $dateLabel, 'time' => $timeLabel, 'teamType' => $teamTypeLabel),
					'friendlymatch_accept',
					'friendly-matches',
					'tab=my&scope=' . ($hostIsNational ? 'national&nt_team_type=' . $hostNtType : 'club'),
					$hostIsNational ? null : $hostEffectiveClubId
				);
			}
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('friendlymatch_accept_success'),
			getMessage('friendlymatch_accept_success_details')
		));
		return 'friendly-matches';
	}
}

?>
