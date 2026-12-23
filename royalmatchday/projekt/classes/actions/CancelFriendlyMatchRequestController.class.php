<?php

class CancelFriendlyMatchRequestController implements IActionController {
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
		if ($requestId < 1) {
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
		if (!in_array((int) $request['host_base_club_id'], $allowedBaseClubIds, true)) {
			throw new Exception(getMessage('friendlymatch_err_not_allowed'));
		}

		$this->_db->queryUpdate(array(
			'status' => 'cancelled',
			'response_ts' => (string) getNowAsTimestamp()
		), 'friendly_match_request', "id = %d", $requestId);

		// Notify guest about cancellation (direct invitations).
		if (class_exists('NotificationsDataService') && class_exists('TeamsDataService')) {
			$guestEffectiveClubId = (int) ($request['guest_effective_club_id'] ?? 0);
			if ($guestEffectiveClubId > 0) {
				$guestUserId = FriendlyMatchRequestService::getUserIdByClubId($this->_db, $guestEffectiveClubId);
				if ($guestUserId > 0) {
					$hostEffectiveClubId = (int) ($request['host_effective_club_id'] ?? 0);
					$hostTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $hostEffectiveClubId);
					$hostTeamName = isset($hostTeam['team_name']) ? (string) $hostTeam['team_name'] : '';

					$teamType = (string) ($request['team_type'] ?? 'first');
					$isNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $hostEffectiveClubId)
						|| FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $guestEffectiveClubId);
					if ($teamType === 'reserve') {
						$teamTypeLabel = getMessage('friendlymatch_team_reserve');
					} elseif ($teamType === 'u19') {
						$teamTypeLabel = getMessage('friendlymatch_team_national_u19');
					} else {
						$teamTypeLabel = $isNational ? getMessage('friendlymatch_team_national_a') : getMessage('friendlymatch_team_first');
					}

					$dateTs = (int) ($request['match_ts'] ?? 0);
					$dateLabel = getFormattedDate($dateTs);
					$timeLabel = date(getConfig('time_format'), $dateTs);
					$notificationTeamId = FriendlyMatchRequestService::isNationalTeamClub($this->_db, $guestEffectiveClubId)
						? null
						: $guestEffectiveClubId;

					NotificationsDataService::createNotification(
						$this->_websoccer,
						$this->_db,
						$guestUserId,
						'friendlymatch_cancel_notification',
						array(
							'club' => $hostTeamName,
							'date' => $dateLabel,
							'time' => $timeLabel,
							'teamType' => $teamTypeLabel
						),
						'friendlymatch_cancel',
						'friendly-matches',
						'tab=my',
						$notificationTeamId
					);
				}
			}
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('friendlymatch_cancel_success'), ''));
		return 'friendly-matches';
	}
}

?>
