<?php

class FriendlyMatchRequestService {

	private static $_schemaChecked = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaChecked) {
			return;
		}
		if (!self::hasTable($db, 'friendly_match_request')) {
			$sql = "CREATE TABLE `friendly_match_request` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`created_ts` int(11) NOT NULL,
				`match_ts` int(11) NOT NULL,
				`expires_ts` int(11) NOT NULL,
				`host_base_club_id` int(10) NOT NULL,
				`host_effective_club_id` int(10) NOT NULL,
				`guest_base_club_id` int(10) DEFAULT NULL,
				`guest_effective_club_id` int(10) DEFAULT NULL,
				`team_type` enum('first','reserve','u19') NOT NULL DEFAULT 'first',
				`mode` enum('direct','open') NOT NULL DEFAULT 'open',
				`status` enum('pending','accepted','declined','expired','cancelled') NOT NULL DEFAULT 'pending',
				`created_by_user_id` int(10) NOT NULL,
				`responded_by_user_id` int(10) DEFAULT NULL,
				`response_ts` int(11) DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_fmr_status` (`status`),
				KEY `idx_fmr_matchts` (`match_ts`),
				KEY `idx_fmr_host` (`host_base_club_id`),
				KEY `idx_fmr_guest` (`guest_base_club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8";
			@$db->connection->query($sql);
		}
		if (!self::hasTable($db, 'friendly_match_block_window')) {
			$sql = "CREATE TABLE `friendly_match_block_window` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`date_from` date DEFAULT NULL,
				`date_to` date DEFAULT NULL,
				`weekday` tinyint(1) DEFAULT NULL,
				`time_from` varchar(5) NOT NULL DEFAULT '00:00',
				`time_to` varchar(5) NOT NULL DEFAULT '23:59',
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`note` varchar(255) DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_fmbw_active` (`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8";
			@$db->connection->query($sql);
		}
		// Backward-compatible enum extension for national U19 friendlies.
		$colRes = @$db->connection->query("SHOW COLUMNS FROM `friendly_match_request` LIKE 'team_type'");
		if ($colRes) {
			$col = $colRes->fetch_assoc();
			$colRes->free();
			$typeDef = strtolower((string) ($col['Type'] ?? ''));
			if ($typeDef !== '' && strpos($typeDef, "'u19'") === false) {
				@$db->connection->query("ALTER TABLE `friendly_match_request` MODIFY `team_type` enum('first','reserve','u19') NOT NULL DEFAULT 'first'");
			}
		}
		self::$_schemaChecked = true;
	}

	public static function cleanupExpired(DbConnection $db) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		// NOTE: We can optionally create notifications here, but the notification service requires WebSoccer.
		// The actual implementation is done in the overloaded method with WebSoccer.
		$db->queryUpdate(
			array('status' => 'expired', 'response_ts' => (string) $now),
			'friendly_match_request',
			"status = 'pending' AND (match_ts < %d OR expires_ts < %d)",
			array($now, $now)
		);
	}

	/**
	 * Cleanup expired requests and notify involved managers.
	 */
	public static function cleanupExpiredWithNotifications(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();

		// Load first (for club/user names & ids), then update.
		$expiredRows = array();
		$res = $db->querySelect(
			'*',
			'friendly_match_request',
			"status = 'pending' AND (match_ts < %d OR expires_ts < %d)",
			array($now, $now)
		);
		while ($row = $res->fetch_array()) {
			$expiredRows[] = $row;
		}
		$res->free();

		if (!count($expiredRows)) {
			return;
		}

		foreach ($expiredRows as $row) {
			$requestId = (int) ($row['id'] ?? 0);
			if ($requestId < 1) {
				continue;
			}

			// Try to expire only if still pending (prevents duplicate notifications).
			$db->queryUpdate(
				array('status' => 'expired', 'response_ts' => (string) $now),
				'friendly_match_request',
				'id = %d AND status = \'pending\'',
				array($requestId)
			);

			// queryUpdate returns void in this codebase; use mysqli affected_rows instead.
			if (!isset($db->connection->affected_rows) || (int) $db->connection->affected_rows < 1) {
				continue;
			}

			$hostEffectiveClubId = (int) ($row['host_effective_club_id'] ?? 0);
			$guestEffectiveClubId = (int) ($row['guest_effective_club_id'] ?? 0);

			$hostUserId = self::getUserIdByClubId($db, $hostEffectiveClubId);
			$guestUserId = $guestEffectiveClubId > 0 ? self::getUserIdByClubId($db, $guestEffectiveClubId) : 0;
			$hostNotificationTeamId = self::isNationalTeamClub($db, $hostEffectiveClubId) ? null : $hostEffectiveClubId;
			$guestNotificationTeamId = self::isNationalTeamClub($db, $guestEffectiveClubId) ? null : $guestEffectiveClubId;

			$matchTs = (int) ($row['match_ts'] ?? 0);
			$dateLabel = getFormattedDate($matchTs);
			$timeLabel = date(getConfig('time_format'), $matchTs);

			$teamType = (string) ($row['team_type'] ?? 'first');
			$isNationalContext = self::isNationalTeamClub($db, $hostEffectiveClubId) || self::isNationalTeamClub($db, $guestEffectiveClubId);
			if ($teamType === 'reserve') {
				$teamTypeLabel = getMessage('friendlymatch_team_reserve');
			} elseif ($teamType === 'u19') {
				$teamTypeLabel = getMessage('friendlymatch_team_national_u19');
			} else {
				$teamTypeLabel = $isNationalContext ? getMessage('friendlymatch_team_national_a') : getMessage('friendlymatch_team_first');
			}

			$mode = (string) ($row['mode'] ?? 'open');
			$isDirect = ($mode === 'direct');

			$hostTeamName = self::getClubNameById($db, $hostEffectiveClubId);
			$guestTeamName = $guestEffectiveClubId > 0 ? self::getClubNameById($db, $guestEffectiveClubId) : '';

			if ($isDirect) {
				// Host recipient: other party is the guest.
				if (class_exists('NotificationsDataService') && $hostUserId > 0 && strlen($guestTeamName)) {
					NotificationsDataService::createNotification(
						$websoccer,
						$db,
						$hostUserId,
						'friendlymatch_expired_notification',
						array(
							'club' => $guestTeamName,
							'date' => $dateLabel,
							'time' => $timeLabel,
							'teamType' => $teamTypeLabel
						),
						'friendlymatch_direct',
						'friendly-matches',
						'tab=my',
						$hostNotificationTeamId
					);
				}

				// Guest recipient: other party is the host.
				if (class_exists('NotificationsDataService') && $guestUserId > 0 && strlen($hostTeamName)) {
					NotificationsDataService::createNotification(
						$websoccer,
						$db,
						$guestUserId,
						'friendlymatch_expired_notification',
						array(
							'club' => $hostTeamName,
							'date' => $dateLabel,
							'time' => $timeLabel,
							'teamType' => $teamTypeLabel
						),
						'friendlymatch_direct',
						'friendly-matches',
						'tab=my',
						$guestNotificationTeamId
					);
				}
			} else {
				// Open request: notify only the host (the guest is unknown).
				if (class_exists('NotificationsDataService') && $hostUserId > 0) {
					NotificationsDataService::createNotification(
						$websoccer,
						$db,
						$hostUserId,
						'friendlymatch_expired_open_notification',
						array(
							'date' => $dateLabel,
							'time' => $timeLabel
						),
						'friendlymatch_open',
						'friendly-matches',
						'tab=my',
						$hostNotificationTeamId
					);
				}
			}
		}
	}

	private static function getClubNameById(DbConnection $db, int $clubId): string {
		if ($clubId < 1) {
			return '';
		}
		$res = $db->querySelect('name', 'verein', 'id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (string) ($row['name'] ?? '');
	}

	public static function resolveTeamTypeForClub(DbConnection $db, $clubId, $teamType) {
		$clubId = (int) $clubId;
		$teamType = strtolower(trim((string) $teamType));
		if (self::isNationalTeamClub($db, $clubId)) {
			if ($teamType === 'reserve') {
				throw new Exception(getMessage('friendlymatch_err_no_reserve_team'));
			}
			return array(
				'base_club_id' => $clubId,
				'effective_club_id' => $clubId,
				'team_type' => ($teamType === 'u19' ? 'u19' : 'first')
			);
		}
		$linked = ReserveTeamsDataService::getLinkedClubsByClubId($db, $clubId);
		if ($teamType === 'reserve') {
			if ((int) $linked['reserve_club_id'] < 1) {
				throw new Exception(getMessage('friendlymatch_err_no_reserve_team'));
			}
			return array(
				'base_club_id' => (int) $linked['professional_club_id'],
				'effective_club_id' => (int) $linked['reserve_club_id'],
				'team_type' => 'reserve'
			);
		}
		return array(
			'base_club_id' => (int) $linked['professional_club_id'],
			'effective_club_id' => (int) $linked['professional_club_id'],
			'team_type' => 'first'
		);
	}

	public static function getAiMinimumLeadMinutes() {
		return max(20, min(720, (int) getConfig('friendly_ai_min_lead_minutes', 20)));
	}

	public static function getAiEarliestMatchTimestamp() {
		$minimumTs = (int) getNowAsTimestamp() + (self::getAiMinimumLeadMinutes() * 60);
		return (int) (ceil($minimumTs / 60) * 60);
	}

	public static function assertFriendlyCreationAllowed(DbConnection $db, $effectiveClubId, $matchTs, $ignoreRequestId = 0, $minimumLeadMinutes = null) {
		$now = getNowAsTimestamp();
		$minLead = ($minimumLeadMinutes === null)
			? max(5, (int) getConfig('friendly_match_min_lead_minutes'))
			: max(5, (int) $minimumLeadMinutes);
		$maxFutureDays = max(1, (int) getConfig('friendly_match_max_futuredays'));
		if ((int) $matchTs < ($now + ($minLead * 60))) {
			throw new Exception(getMessage('friendlymatch_err_min_lead', $minLead));
		}
		if ((int) $matchTs > ($now + ($maxFutureDays * 86400))) {
			throw new Exception(getMessage('friendlymatch_err_max_future_days', $maxFutureDays));
		}
		if (self::isBlockedByWindow($db, $matchTs)) {
			throw new Exception(getMessage('friendlymatch_err_blocked_timeslot'));
		}
		if (class_exists('CompetitionPlanningService')) {
			$blockingMatch = CompetitionPlanningService::findBlockingCompetitionMatch(
				$db,
				(int) $effectiveClubId,
				(int) $matchTs
			);
			if ($blockingMatch) {
				throw new Exception(getMessage(
					'friendlymatch_err_competition_buffer',
					array(
						(string) ($blockingMatch['competition_name'] ?? 'Pflichtspiel'),
						getFormattedDate((int) $blockingMatch['datum']),
						date(getConfig('time_format'), (int) $blockingMatch['datum']),
						CompetitionPlanningService::getFriendlyBufferMinutes()
					)
				));
			}
		}
		if (self::hasMatchAtTimestamp($db, $effectiveClubId, $matchTs)) {
			throw new BusinessRuleException(getMessage('friendlymatch_err_team_already_booked'));
		}
		if (self::hasPendingRequestAtTimestamp($db, $effectiveClubId, $matchTs, $ignoreRequestId)) {
			throw new BusinessRuleException(getMessage('friendlymatch_err_team_already_booked'));
		}
	}

	public static function hasMatchAtTimestamp(DbConnection $db, $effectiveClubId, $matchTs) {
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'spiel',
			"(home_verein = %d OR gast_verein = %d) AND datum = %d",
			array((int) $effectiveClubId, (int) $effectiveClubId, (int) $matchTs),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return ((int) ($row['hits'] ?? 0)) > 0;
	}

	public static function hasPendingRequestAtTimestamp(DbConnection $db, $effectiveClubId, $matchTs, $ignoreRequestId = 0) {
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'friendly_match_request',
			"status = 'pending' AND id <> %d AND match_ts = %d AND (host_effective_club_id = %d OR guest_effective_club_id = %d)",
			array((int) $ignoreRequestId, (int) $matchTs, (int) $effectiveClubId, (int) $effectiveClubId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return ((int) ($row['hits'] ?? 0)) > 0;
	}

	public static function isBlockedByWindow(DbConnection $db, $matchTs) {
		$date = date('Y-m-d', (int) $matchTs);
		$time = date('H:i', (int) $matchTs);
		$weekday = (int) date('N', (int) $matchTs);
		$res = $db->querySelect('*', 'friendly_match_block_window', "active = '1'");
		while ($row = $res->fetch_array()) {
			if (strlen((string) $row['date_from']) && $date < $row['date_from']) {
				continue;
			}
			if (strlen((string) $row['date_to']) && $date > $row['date_to']) {
				continue;
			}
			if ((int) $row['weekday'] > 0 && (int) $row['weekday'] !== $weekday) {
				continue;
			}
			$from = strlen((string) $row['time_from']) ? (string) $row['time_from'] : '00:00';
			$to = strlen((string) $row['time_to']) ? (string) $row['time_to'] : '23:59';
			if ($from <= $to) {
				if ($time >= $from && $time <= $to) {
					$res->free();
					return true;
				}
			} else {
				if ($time >= $from || $time <= $to) {
					$res->free();
					return true;
				}
			}
		}
		$res->free();
		return false;
	}

	public static function createFriendlyMatch(DbConnection $db, array $requestRow) {
		$hostUserId = self::getUserIdByClubId($db, (int) $requestRow['host_base_club_id']);
		$guestUserId = self::getUserIdByClubId($db, (int) $requestRow['guest_base_club_id']);
		$insert = array(
			'spieltyp' => 'Freundschaft',
			'datum' => (string) ((int) $requestRow['match_ts']),
			'home_verein' => (string) ((int) $requestRow['host_effective_club_id']),
			'gast_verein' => (string) ((int) $requestRow['guest_effective_club_id']),
			'home_user_id' => $hostUserId > 0 ? (string) $hostUserId : null,
			'gast_user_id' => $guestUserId > 0 ? (string) $guestUserId : null,
			'berechnet' => '0',
			'blocked' => '0'
		);
		if (class_exists('ClubWorldRankingService')) {
			try {
				$currentSeasonId = (int) ClubWorldRankingService::getCurrentSeasonId($db);
				if ($currentSeasonId > 0) $insert['saison_id'] = (string) $currentSeasonId;
			} catch (Exception $e) { }
		}
		$hostId = (int) $requestRow['host_effective_club_id'];
		if ($hostId > 0 && class_exists('StadiumsDataService')) {
			$hRes = $db->querySelect('nationalteam', 'verein', 'id = %d', $hostId, 1);
			$hRow = $hRes->fetch_array();
			$hRes->free();
			if ($hRow && (string) ($hRow['nationalteam'] ?? '') === '1') {
				$sid = StadiumsDataService::resolveStadiumIdForNationalTeamHomeFriendly($db, $hostId);
				if ($sid > 0) {
					$insert['stadion_id'] = (string) $sid;
				}
			}
		}
		$db->queryInsert($insert, 'spiel');
		$matchId = (int) $db->getLastInsertedId();

		// Ensure referee is set already at scheduling time (preview should never show "no referee").
		if ($matchId > 0 && class_exists('RefereeDataService')) {
			$matchinfo = array(
				'match_id' => $matchId,
				'referee_id' => 0,
				'minutes' => 0,
				'type' => 'Freundschaft',
				'home_id' => (int) $requestRow['host_effective_club_id'],
				'guest_id' => (int) $requestRow['guest_effective_club_id'],
				'home_match_country' => '',
				'match_league_id' => 0,
				'cup_name' => '',
				'cup_roundname' => '',
			);
			try {
				$rid = RefereeDataService::pickRefereeForMatch($db, $matchinfo);
				if ($rid > 0) {
					$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $matchId);
				}
			} catch (Exception $e) {
				// ignore
			}
		}

		return $matchId;
	}

	public static function getUserIdByClubId(DbConnection $db, $clubId) {
		// Reserve teams can have user_id only on the linked professional club (parent_club_id).
		$from = 'verein AS C LEFT JOIN verein AS P ON P.id = C.parent_club_id';
		$res = $db->querySelect(
			'(CASE WHEN C.is_reserve = 1 THEN COALESCE(P.user_id, C.user_id) ELSE C.user_id END) AS user_id',
			$from,
			'C.id = %d',
			(int) $clubId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['user_id'] ?? 0);
	}

	public static function getRequestById(DbConnection $db, $id) {
		$res = $db->querySelect('*', 'friendly_match_request', 'id = %d', (int) $id, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	/** Finds a real managed opponent for automatic matchmaking. */
	public static function findMatchmakingOpponent(DbConnection $db, $hostBaseClubId, $hostEffectiveClubId, $matchTs, $teamType, $strengthMin, $strengthMax, $region) {
		$hostBaseClubId = (int) $hostBaseClubId;
		$strengthMin = max(0, min(100, (int) $strengthMin));
		$strengthMax = max($strengthMin, min(100, (int) $strengthMax));
		$isNational = self::isNationalTeamClub($db, $hostEffectiveClubId) ? 1 : 0;
		$region = strtolower(trim((string) $region));
		$sql = "SELECT C.id,C.strength FROM verein C LEFT JOIN liga L ON L.id=C.liga_id WHERE C.status='1' AND C.is_reserve='0' AND C.id<>".$hostBaseClubId." AND C.nationalteam='".$isNational."' AND COALESCE(L.visibility_mode,'active')='active' AND C.strength BETWEEN ".$strengthMin." AND ".$strengthMax;
		if (!$isNational) $sql .= ' AND C.user_id IS NOT NULL';
		if ($isNational && $teamType === 'u19') $sql .= " AND (C.team_type='u19' OR C.name LIKE '% U19')";
		if ($isNational && $teamType !== 'u19') $sql .= " AND C.name NOT LIKE '% U19'";
		// Region currently uses the league country as a useful, data-backed filter.
		if ($region !== '' && $region !== 'all' && $region !== 'europe') {
			$sql .= " AND LOWER(COALESCE(L.land,''))='".$db->connection->real_escape_string($region)."'";
		}
		$sql .= ' ORDER BY ABS(C.strength-(('.$strengthMin.'+'.$strengthMax.')/2)) ASC,RAND() LIMIT 30';
		$res = @$db->connection->query($sql);
		if (!$res) return 0;
		while ($row = $res->fetch_assoc()) {
			try {
				$guest = self::resolveTeamTypeForClub($db, (int) $row['id'], $teamType);
				self::assertSameFriendlyDomain($db, $hostEffectiveClubId, $guest['effective_club_id']);
				self::assertFriendlyCreationAllowed($db, $guest['effective_club_id'], $matchTs);
				$res->free();
				return (int) $row['id'];
			} catch (Exception $e) { }
		}
		$res->free();
		return 0;
	}

	/**
	 * Dynamischer, täglich wechselnder Pool aus wirklich buchbaren KI-Vereinen.
	 * Es werden bewusst weder alle Computervereine noch belegte Termine gezeigt.
	 */
	public static function getAvailableAiOpponents(DbConnection $db, $hostBaseClubId, $hostEffectiveClubId, $teamType, $limit = 18) {
		$enabled = getConfig('friendly_ai_opponents_enabled', 1);
		if ((int) $enabled !== 1) {
			return array();
		}
		$hostBaseClubId = (int) $hostBaseClubId;
		$hostEffectiveClubId = (int) $hostEffectiveClubId;
		$limitSetting = (int) getConfig('friendly_ai_pool_size', 18);
		if ($limitSetting > 0) {
			$limit = $limitSetting;
		}
		$limit = max(4, min(20, (int) $limit));
		$isNational = self::isNationalTeamClub($db, $hostEffectiveClubId) ? 1 : 0;
		// Hintergrundligen sind hier ausdrücklich zulässig: Sie erweitern die
		// Freundschaftsspiel-Auswahl um Regional- und weitere Unterligen, ohne
		// deaktivierte Ligen freizugeben.
		$includeHidden = ((int) getConfig('friendly_ai_include_hidden_leagues', 1) === 1);
		$now = (int) getNowAsTimestamp();
		$since = $now - (14 * 86400);
		$sql = "SELECT C.id,C.name,C.bild picture,C.strength,L.name league_name,L.land country,"
			. "(SELECT COUNT(*) FROM spiel F WHERE F.spieltyp='Freundschaft' AND F.datum>=" . $since
			. " AND (F.home_verein=C.id OR F.gast_verein=C.id)) recent_friendlies "
			. "FROM verein C LEFT JOIN liga L ON L.id=C.liga_id "
			. "WHERE C.status='1' AND C.is_reserve='0' AND C.id<>" . $hostBaseClubId
			. " AND C.nationalteam='" . $isNational . "' AND COALESCE(C.user_id,0)=0";
		if ($includeHidden) {
			// Hintergrundligen dürfen Gegner stellen, abgeschaltete Ligen nicht.
			$sql .= " AND COALESCE(L.visibility_mode,'active') <> 'disabled'";
		} else {
			$sql .= " AND COALESCE(L.visibility_mode,'active')='active'";
		}
		if ($isNational && $teamType === 'u19') {
			$sql .= " AND (C.team_type='u19' OR C.name LIKE '% U19')";
		} elseif ($isNational) {
			$sql .= " AND (C.team_type IS NULL OR C.team_type='' OR C.team_type IN ('first','national','nationalteam')) AND C.name NOT LIKE '% U19'";
		}
		// Ein größerer Kandidatenraum verhindert, dass die täglich stabile Auswahl
		// nur aus den zuerst gelesenen Oberligen besteht.
		$sql .= ' LIMIT 500';

		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$hostStrength = 50;
		$hostRes = $db->querySelect('strength', 'verein', 'id = %d', $hostEffectiveClubId, 1);
		$hostRow = $hostRes ? $hostRes->fetch_array() : null;
		if ($hostRes) { $hostRes->free(); }
		if ($hostRow) { $hostStrength = (int) ($hostRow['strength'] ?? 50); }
		$dayKey = date('Y-m-d', $now);
		$candidates = array();
		while ($row = $res->fetch_assoc()) {
			$clubId = (int) $row['id'];
			$recent = (int) ($row['recent_friendlies'] ?? 0);
			if ($recent >= 3) {
				continue;
			}
			$roll = self::stableAiRoll($dayKey . '|pool|' . $clubId);
			$strengthGap = abs($hostStrength - (int) ($row['strength'] ?? 50));
			// Nähe bei Stärke hilft, ist aber kein harter Ausschluss.
			$row['_pool_score'] = $roll - ($strengthGap * 2) - ($recent * 18);
			$candidates[] = $row;
		}
		$res->free();
		usort($candidates, function ($a, $b) {
			return (int) $b['_pool_score'] <=> (int) $a['_pool_score'];
		});

		$out = array();
		foreach ($candidates as $row) {
			$interestRoll = self::stableAiRoll($dayKey . '|interest|' . (int) $row['id']);
			$reasonRoll = self::stableAiRoll($dayKey . '|reason|' . (int) $row['id']) % 3;
			$row['availability_state'] = $interestRoll >= 70 ? 'searching' : 'open';
			$row['availability_label'] = $interestRoll >= 70 ? 'Aktiv auf Gegnersuche' : 'Offen für Testspiel';
			$row['interest_reason'] = $reasonRoll === 0
				? 'Möchte Rotation testen'
				: ($reasonRoll === 1 ? 'Vorbereitungsspiel gesucht' : 'Ruhige Spielwoche');
			unset($row['_pool_score']);
			$out[] = $row;
			if (count($out) >= $limit) {
				break;
			}
		}
		return $out;
	}

	public static function assertValidAiOffer(DbConnection $db, $hostBaseClubId, $hostEffectiveClubId, $teamType, $opponentClubId, $matchTs) {
		$opponentClubId = (int) $opponentClubId;
		$matchTs = (int) $matchTs;
		foreach (self::getAvailableAiOpponents($db, $hostBaseClubId, $hostEffectiveClubId, $teamType, 20) as $club) {
			if ((int) $club['id'] !== $opponentClubId) {
				continue;
			}
			return true;
		}
		throw new Exception(getMessage('friendlymatch_err_ai_offer_expired'));
	}

	private static function stableAiRoll($seed) {
		return (int) sprintf('%u', crc32((string) $seed)) % 101;
	}

	public static function isNationalTeamClub(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		$res = $db->querySelect('nationalteam,team_type', 'verein', 'id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ((string) ($row['nationalteam'] ?? '0') === '1') {
			return true;
		}
		$tt = strtolower(trim((string) ($row['team_type'] ?? '')));
		return in_array($tt, array('national', 'nationalteam', 'u19'), true);
	}

	public static function assertSameFriendlyDomain(DbConnection $db, $hostEffectiveClubId, $guestEffectiveClubId) {
		$hostIsNational = self::isNationalTeamClub($db, (int) $hostEffectiveClubId);
		$guestIsNational = self::isNationalTeamClub($db, (int) $guestEffectiveClubId);
		if ($hostIsNational !== $guestIsNational) {
			throw new Exception(getMessage('friendlymatch_err_invalid_opponent'));
		}
	}

	public static function getStatusLabelKey($status) {
		return 'friendlymatch_status_' . strtolower((string) $status);
	}

	private static function hasTable(DbConnection $db, $table) {
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}
}

?>
