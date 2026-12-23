<?php

class CreateFriendlyMatchRequestController implements IActionController {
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

		$user = $this->_websoccer->getUser();
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}

		$mode = strtolower(trim((string) ($parameters['mode'] ?? 'open')));
		$isAiRequest = ($mode === 'ai');
		$teamType = strtolower(trim((string) ($parameters['team_type'] ?? 'first')));
		$opponentClubId = (int) ($parameters['opponent_club_id'] ?? 0);
		if ($isAiRequest) {
			$date = trim((string) ($parameters['matchdate'] ?? ''));
			$time = trim((string) ($parameters['matchtime'] ?? ''));
			if ($date !== '' && $time !== '') {
				$dt = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
				if (!$dt) {
					throw new Exception(getMessage('friendlymatch_err_invalid_date'));
				}
				$matchTs = (int) $dt->getTimestamp();
			} else {
				// Kompatibilität mit bereits geöffneten Seiten, die noch einen Slot senden.
				$matchTs = (int) ($parameters['ai_slot'] ?? 0);
			}
			$teamType = 'first';
		} else {
			$date = trim((string) ($parameters['matchdate'] ?? ''));
			$time = trim((string) ($parameters['matchtime'] ?? ''));
			$dt = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
			if (!$dt) {
				throw new Exception(getMessage('friendlymatch_err_invalid_date'));
			}
			$matchTs = (int) $dt->getTimestamp();
		}

		$scope = strtolower(trim((string) ($parameters['scope'] ?? '')));
		if ($scope === '') {
			$scope = strtolower(trim((string) $this->_websoccer->getRequestParameter('scope')));
		}
		if ($scope !== 'national') {
			$scope = 'club';
		}
		$requestedNtType = strtolower(trim((string) ($parameters['nt_team_type'] ?? $this->_websoccer->getRequestParameter('nt_team_type'))));
		if ($scope === 'national' && $requestedNtType === 'u19') {
			$teamType = 'u19';
		}
		$nationalTeamId = class_exists('NationalteamsDataService')
			? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType === 'u19' ? 'u19' : 'first')
			: 0;
		if ($scope === 'national') {
			if ($nationalTeamId < 1) {
				throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
			}
			// Nationalteams support A-team and U19 (no reserve).
			if ($teamType !== 'u19') {
				$teamType = 'first';
			}
		}
		$hostClubId = ($scope === 'national' && $nationalTeamId > 0) ? $nationalTeamId : $clubId;
		$host = FriendlyMatchRequestService::resolveTeamTypeForClub($this->_db, $hostClubId, $teamType);
		if ($isAiRequest && $scope !== 'club') {
			throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
		}
		if ($isAiRequest) {
			FriendlyMatchRequestService::assertValidAiOffer(
				$this->_db,
				(int) $host['base_club_id'],
				(int) $host['effective_club_id'],
				$host['team_type'],
				$opponentClubId,
				$matchTs
			);
		}
		FriendlyMatchRequestService::assertFriendlyCreationAllowed(
			$this->_db,
			$host['effective_club_id'],
			$matchTs,
			0,
			$isAiRequest ? FriendlyMatchRequestService::getAiMinimumLeadMinutes() : null
		);
		if (class_exists('NationalteamFriendlyLimitService')) {
			NationalteamFriendlyLimitService::assertWithinDailyLimit($this->_db, (int) $host['effective_club_id'], $matchTs);
		}

		$maxOpen = max(1, (int) getConfig('friendly_match_max_open_requests_per_team'));
		$res = $this->_db->querySelect('COUNT(*) AS hits', 'friendly_match_request', "status = 'pending' AND host_base_club_id = %d", (int) $host['base_club_id'], 1);
		$hits = $res->fetch_array();
		$res->free();
		if ((int) ($hits['hits'] ?? 0) >= $maxOpen) {
			throw new Exception(getMessage('friendlymatch_err_too_many_open_requests', $maxOpen));
		}

		if ($mode === 'matchmaking') {
			$opponentClubId = FriendlyMatchRequestService::findMatchmakingOpponent(
				$this->_db, $host['base_club_id'], $host['effective_club_id'], $matchTs, $host['team_type'],
				(int) ($parameters['strength_min'] ?? 0), (int) ($parameters['strength_max'] ?? 100),
				(string) ($parameters['region'] ?? 'all')
			);
			if ($opponentClubId < 1) throw new Exception(getMessage('friendlymatch_err_no_matchmaking_opponent'));
			$mode = 'direct';
		}

		$guestBase = null;
		$guestEffective = null;
		if ($mode === 'direct' || $isAiRequest) {
			if ($opponentClubId < 1) {
				throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
			}
			$guest = FriendlyMatchRequestService::resolveTeamTypeForClub($this->_db, $opponentClubId, $teamType);
			$guestBase = (int) $guest['base_club_id'];
			$guestEffective = (int) $guest['effective_club_id'];
			if (!$isAiRequest && class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($this->_db, $guestBase)) {
				throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
			}
			if ($scope === 'national' && !FriendlyMatchRequestService::isNationalTeamClub($this->_db, (int) $guestEffective)) {
				throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
			}
			if ($scope === 'national' && $teamType === 'u19') {
				$gr = $this->_db->querySelect('team_type,name', 'verein', 'id = %d', (int) $guestEffective, 1);
				$grow = $gr ? $gr->fetch_array() : null;
				if ($gr) { $gr->free(); }
				$gType = strtolower(trim((string) ($grow['team_type'] ?? '')));
				$gName = strtolower(trim((string) ($grow['name'] ?? '')));
				$isU19Guest = ($gType === 'u19' || (strpos($gName, ' u19') !== false));
				if (!$isU19Guest) {
					throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
				}
			}
			if ($scope === 'national' && $teamType === 'first') {
				$gr = $this->_db->querySelect('team_type,name', 'verein', 'id = %d', (int) $guestEffective, 1);
				$grow = $gr ? $gr->fetch_array() : null;
				if ($gr) { $gr->free(); }
				$gType = strtolower(trim((string) ($grow['team_type'] ?? '')));
				$gName = strtolower(trim((string) ($grow['name'] ?? '')));
				$isU19Guest = ($gType === 'u19' || (strpos($gName, ' u19') !== false));
				if ($isU19Guest) {
					throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
				}
			}
			if ($guestBase === (int) $host['base_club_id']) {
				throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
			}
			FriendlyMatchRequestService::assertSameFriendlyDomain(
				$this->_db,
				(int) $host['effective_club_id'],
				(int) $guestEffective
			);
			FriendlyMatchRequestService::assertFriendlyCreationAllowed(
				$this->_db,
				$guestEffective,
				$matchTs,
				0,
				$isAiRequest ? FriendlyMatchRequestService::getAiMinimumLeadMinutes() : null
			);
			if (class_exists('NationalteamFriendlyLimitService')) {
				NationalteamFriendlyLimitService::assertWithinDailyLimit($this->_db, $guestEffective, $matchTs);
			}
			$mode = 'direct';
		} else {
			$mode = 'open';
		}

		$expireHours = max(1, (int) getConfig('friendly_match_request_expire_hours'));
		$expiresTs = min($matchTs, getNowAsTimestamp() + ($expireHours * 3600));
		$this->_db->queryInsert(array(
			'created_ts' => (string) getNowAsTimestamp(),
			'match_ts' => (string) $matchTs,
			'expires_ts' => (string) $expiresTs,
			'host_base_club_id' => (string) $host['base_club_id'],
			'host_effective_club_id' => (string) $host['effective_club_id'],
			'guest_base_club_id' => $guestBase ? (string) $guestBase : '',
			'guest_effective_club_id' => $guestEffective ? (string) $guestEffective : '',
			'team_type' => $host['team_type'],
			'mode' => $mode,
			'status' => 'pending',
			'created_by_user_id' => (string) $user->id
		), 'friendly_match_request');
		$requestId = (int) $this->_db->getLastInsertedId();
		if ($isAiRequest && $requestId > 0) {
			$requestRow = FriendlyMatchRequestService::getRequestById($this->_db, $requestId);
			$matchId = $requestRow ? FriendlyMatchRequestService::createFriendlyMatch($this->_db, $requestRow) : 0;
			if ($matchId < 1) {
				throw new Exception(getMessage('friendlymatch_err_ai_booking_failed'));
			}
			$this->_db->queryUpdate(array(
				'status' => 'accepted',
				'response_ts' => (string) getNowAsTimestamp(),
			), 'friendly_match_request', 'id = %d', $requestId);
		}

		// Push notification for direct invitations (including national teams).
		if ($mode === 'direct' && class_exists('NotificationsDataService') && $guestEffective > 0 && $requestId > 0) {
			$guestUserId = FriendlyMatchRequestService::getUserIdByClubId($this->_db, (int) $guestEffective);
			if ($guestUserId > 0) {
				$hostTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $host['effective_club_id']);
				$hostName = isset($hostTeam['team_name']) ? (string) $hostTeam['team_name'] : '';
				$dateLabel = getFormattedDate((int) $matchTs);
				$timeLabel = date(getConfig('time_format'), (int) $matchTs);
				$teamTypeLabel = ($host['team_type'] === 'u19')
					? getMessage('friendlymatch_team_national_u19')
					: (($scope === 'national') ? getMessage('friendlymatch_team_national_a') : getMessage('friendlymatch_team_first'));
				$notificationTeamId = ($scope === 'national') ? null : (int) $guest['effective_club_id'];
				NotificationsDataService::createNotification(
					$this->_websoccer,
					$this->_db,
					$guestUserId,
					'friendlymatch_direct_notification',
					array(
						'club' => $hostName,
						'date' => $dateLabel,
						'time' => $timeLabel,
						'teamType' => $teamTypeLabel
					),
					'friendlymatch_direct',
					'friendly-matches',
					'tab=incoming&scope=' . $scope . (($scope === 'national') ? ('&nt_team_type=' . ($host['team_type'] === 'u19' ? 'u19' : 'first')) : ''),
					$notificationTeamId
				);
			}
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage($isAiRequest ? 'friendlymatch_ai_create_success' : 'friendlymatch_create_success'),
			''
		));
		return 'friendly-matches';
	}
}

?>
