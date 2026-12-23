<?php
/**
 * Fan ecosystem: profile, growth and expectations.
 */
class FanEcosystemService {
	const TABLE_PROFILE = 'club_fan_profile';
	const TABLE_HISTORY = 'club_fan_history';
	const TABLE_RULE = 'faneco_rule';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_PROFILE . "` (
				`club_id` int(10) NOT NULL,
				`fans_total` int(11) NOT NULL DEFAULT 0,
				`fan_mood` tinyint(3) NOT NULL DEFAULT 70,
				`hardcore_pct` decimal(5,2) NOT NULL DEFAULT 15.00,
				`core_pct` decimal(5,2) NOT NULL DEFAULT 35.00,
				`family_pct` decimal(5,2) NOT NULL DEFAULT 20.00,
				`fairweather_pct` decimal(5,2) NOT NULL DEFAULT 15.00,
				`casual_pct` decimal(5,2) NOT NULL DEFAULT 10.00,
				`corporate_pct` decimal(5,2) NOT NULL DEFAULT 5.00,
				`last_growth_pct` decimal(6,3) NOT NULL DEFAULT 0.000,
				`fanbase_initialized` tinyint(1) NOT NULL DEFAULT 0,
				`fanbase_market_value` bigint(20) NOT NULL DEFAULT 0,
				`fanbase_initialized_at` int(11) NOT NULL DEFAULT 0,
				`win_streak` smallint(5) NOT NULL DEFAULT 0,
				`loss_streak` smallint(5) NOT NULL DEFAULT 0,
				`win_streak_rewarded` smallint(5) NOT NULL DEFAULT 0,
				`loss_streak_rewarded` smallint(5) NOT NULL DEFAULT 0,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_HISTORY . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`event_ts` int(11) NOT NULL,
				`event_key` varchar(64) NOT NULL,
				`event_ref` varchar(96) DEFAULT NULL,
				`fans_before` int(11) NOT NULL DEFAULT 0,
				`fans_after` int(11) NOT NULL DEFAULT 0,
				`growth_pct` decimal(6,3) NOT NULL DEFAULT 0.000,
				`mood_after` tinyint(3) NOT NULL DEFAULT 70,
				PRIMARY KEY (`id`),
				KEY `idx_fanhist_club_ts` (`club_id`,`event_ts`),
				UNIQUE KEY `uniq_fanhist_event_ref` (`club_id`,`event_ref`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_RULE . "` (
				`event_key` varchar(64) NOT NULL,
				`threshold_value` decimal(8,3) NOT NULL DEFAULT 0.000,
				`cooldown_hours` int(11) NOT NULL DEFAULT 24,
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`event_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		self::seedRules($db);
	}

	public static function getProfileForClub(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1 || !self::isEligibleClub($db, $clubId)) {
			return null;
		}
		self::ensureProfileExists($db, $clubId);
		$res = $db->querySelect('*', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return null;
		}

		$fansTotal = self::resolveFansTotal($db, $clubId, (int) ($row['fans_total'] ?? 0));
		$types = self::buildTypePayload($fansTotal, $row);
		$types['regular'] = $types['core'];
		$types['success'] = $types['fairweather'];
		$nextHome = self::getNextHomeMatchInfo($db, $clubId);
		$attendance = self::computeAttendanceForecast($db, $clubId, $fansTotal, (int) ($row['fan_mood'] ?? 70), $types, $nextHome);
		$occupancy = (float) ($attendance['utilization_pct'] ?? 0);
		$attendance['occupancy_pct'] = $occupancy;
		$attendance['demand_key'] = $occupancy >= 95 ? 'demand_very_high' : ($occupancy >= 80 ? 'demand_high' : ($occupancy >= 60 ? 'demand_medium' : 'demand_low'));
		$attendance['risk_key'] = $occupancy >= 95 ? 'risk_high' : ($occupancy >= 80 ? 'risk_medium' : 'risk_low');
		$attendance['top_bonus_pct'] = !empty($attendance['is_topmatch']) ? 30 : 0;
		$attendance['derby_bonus_pct'] = !empty($attendance['is_derby']) ? 20 : 0;
		$attendance['ticket_revenue_est'] = (int) ($attendance['revenue_estimate'] ?? ((int) ($attendance['expected'] ?? 0) * 12));
		$mood = (int) ($row['fan_mood'] ?? 70);
		$growth7d = self::getGrowthForPeriod($db, $clubId, 7, (float) ($row['last_growth_pct'] ?? 0));
		$expectations = self::buildExpectations($db, $clubId, $mood, $attendance);
		foreach ($expectations as &$expectation) {
			$expectation['label'] = (string) ($expectation['text'] ?? '');
		}
		unset($expectation);
		$trend = self::getRecentTrend($db, $clubId, 10);
		$finance = self::computeFinanceOutlook($fansTotal, (int) ($row['fan_mood'] ?? 70), $types, $attendance);
		$finance['ticket_potential'] = (int) ($finance['ticket_income_est'] ?? 0);
		$finance['merch_potential'] = (int) ($finance['merch_income_est'] ?? 0);
		$finance['corporate_potential'] = (int) ($finance['corporate_income_est'] ?? 0);

		return array(
			'fans_total' => $fansTotal,
			'fan_mood' => $mood,
			'mood' => $mood,
			'last_growth_pct' => (float) ($row['last_growth_pct'] ?? 0),
			'growth_7d_pct' => $growth7d,
			'fanbase_status' => $growth7d > 0.15 ? 'growing' : ($growth7d < -0.15 ? 'declining' : 'stable'),
			'mood_status' => $mood >= 90 ? 'euphoric' : ($mood >= 75 ? 'very_positive' : ($mood >= 60 ? 'positive' : ($mood >= 45 ? 'tense' : 'critical'))),
			'types' => $types,
			'attendance' => $attendance,
			'finance' => $finance,
			'expectations' => $expectations,
			'trend' => $trend,
		);
	}

	public static function recordEvent(DbConnection $db, $clubId, $eventKey, $growthPct, $moodDelta, $eventRef = null, int $seasonId = 0) {
		try {
			self::ensureSchema($db);
			$clubId = (int) $clubId;
			if ($clubId < 1 || !self::isEligibleClub($db, $clubId)) return;
			if ($eventRef !== null && self::historyEventExists($db, $clubId, $eventRef)) return;
			self::ensureProfileExists($db, $clubId);
			$res = $db->querySelect('fans_total, fan_mood', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
			$row = $res->fetch_array();
			$res->free();
			if (!$row) return;
			$fansBefore = max(500, self::resolveFansTotal($db, $clubId, (int) ($row['fans_total'] ?? 0)));
			if ((float) $growthPct > 0) {
				$growthPct = (float) $growthPct * self::getSaturationFactor($fansBefore);
			}
			$growthPct = max(-3.0, min(3.0, (float) $growthPct));
			$fansAfter = max(500, (int) round($fansBefore * (1 + $growthPct / 100)));
			$moodAfter = max(15, min(100, (int) ($row['fan_mood'] ?? 70) + (int) $moodDelta));
			$db->queryUpdate(array('fans_total' => $fansAfter, 'fan_mood' => $moodAfter, 'last_growth_pct' => $growthPct, 'updated_ts' => getNowAsTimestamp()), self::TABLE_PROFILE, 'club_id = %d', $clubId);
			if ($fansAfter<$fansBefore) ClubCultureService::enforceCap($db,$clubId,$fansAfter);
			$history = array('club_id' => $clubId, 'event_ts' => getNowAsTimestamp(), 'event_key' => substr((string) $eventKey, 0, 64), 'fans_before' => $fansBefore, 'fans_after' => $fansAfter, 'growth_pct' => $growthPct, 'mood_after' => $moodAfter);
			if ($eventRef !== null && self::columnExists($db, self::TABLE_HISTORY, 'event_ref')) $history['event_ref'] = substr((string) $eventRef, 0, 96);
			self::safeInsertHistory($db, $history);
			self::sampleCenterEvent($db,$clubId,$seasonId,$fansBefore,$eventKey==='relegation'?-2:0,0);
		} catch (Throwable $e) {
			error_log('Fan event could not be recorded: ' . $e->getMessage());
		}
	}

	public static function onMatchCompleted(WebSoccer $websoccer, DbConnection $db, $homeClubId, $guestClubId, $homeGoals, $guestGoals, $isFriendly, array $context = array()) {
		self::ensureSchema($db);
		$homeClubId = (int) $homeClubId;
		$guestClubId = (int) $guestClubId;
		if ($homeClubId < 1 || $guestClubId < 1) {
			return;
		}
		if (!self::isEligibleClub($db, $homeClubId) || !self::isEligibleClub($db, $guestClubId)) {
			return;
		}
		$homeResult = ((int) $homeGoals > (int) $guestGoals) ? 'win' : (((int) $homeGoals < (int) $guestGoals) ? 'loss' : 'draw');
		$guestResult = ($homeResult === 'win') ? 'loss' : (($homeResult === 'loss') ? 'win' : 'draw');
		$homeCtx = isset($context['home']) && is_array($context['home']) ? $context['home'] : array();
		$guestCtx = isset($context['guest']) && is_array($context['guest']) ? $context['guest'] : array();
		$homeCtx['opponent_club_id'] = $guestClubId;
        $homeCtx['home']=true;
		$guestCtx['opponent_club_id'] = $homeClubId;
		self::updateAfterMatchForClub($websoccer, $db, $homeClubId, $homeResult, (bool) $isFriendly, $homeCtx);
		self::updateAfterMatchForClub($websoccer, $db, $guestClubId, $guestResult, (bool) $isFriendly, $guestCtx);
	}

	private static function updateAfterMatchForClub(WebSoccer $websoccer, DbConnection $db, $clubId, $result, $isFriendly, array $context) {
		$matchRef = !empty($context['match_id']) ? 'match:' . (int) $context['match_id'] . ':' . (int) $clubId : null;
		if ($matchRef !== null && self::historyEventExists($db, $clubId, $matchRef)) return;
		self::ensureProfileExists($db, $clubId);
		$res = $db->querySelect('*', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return;
		}
		$fansBefore = max(500, self::resolveFansTotal($db, $clubId, (int) ($row['fans_total'] ?? 0)));
		$mood = (int) ($row['fan_mood'] ?? 70);

		$expectation = self::buildMatchExpectation($db, $clubId, (int) ($context['opponent_club_id'] ?? 0));
		$growth = self::calculateMatchGrowth($result, $expectation);
		$moodDelta = self::calculateMatchMoodDelta($result, $expectation);
		$competitionMultiplier = $isFriendly ? 0.10 : self::competitionMultiplier($context);
		if (!empty($context['is_final'])) $competitionMultiplier *= 1.20;
		$growth *= $competitionMultiplier;
		if (!empty($context['is_derby'])) {
			$growth *= 1.50;
			$moodDelta = (int) round($moodDelta * 1.50);
		}
		if ($growth > 0) {
            $growth *= self::getSaturationFactor($fansBefore);
            if (!$isFriendly && CampusCenterService::ready($db)) $growth*=1+CampusCenterEffects::fanFactor($db,(int)$clubId);
        }
		if (!$isFriendly && !empty($context['home']) && !empty($context['match_id'])
            && empty($context['foreign_stadium']) && CampusFacilityOperations::ready($db)
            && DatabaseMigrationService::isMigrationApplied($db,'202611250002')) {
            $sale=TicketingService::settled($db,(int)$context['match_id']);
            if ($sale && $sale['audience']>0) {
                $cards=CampusCenterEffects::operatingCards($db,(int)$clubId);
                $catering=$cards['catering'] ?? [];
                $pressure=CampusFacilityOperations::ticketPressure($sale);
                if (!empty($catering['operating'])) {
                    $strategy=$catering['preferences']['strategy'] ?? 'balanced';
                    if ($strategy==='premium' && $pressure>1.10) $moodDelta-=min(3,(int)ceil(($pressure-1.10)*5));
                    elseif ($strategy==='friendly') $moodDelta++;
                }
                $sanitary=$cards['sanitary'] ?? [];
                if ($sale['audience']>=7500 && (!$sanitary || CampusFacilityOperations::facilityCapacity($sanitary)<0.35*$sale['audience'])) {
                    $moodDelta--;
                }
            }
        }
        $streak = self::advanceStreaks($row, $result);
		$growth += $streak['growth_bonus'];
		$mood += $moodDelta + $streak['mood_delta'];
		$growth = max(-3.0, min(3.0, $growth));
		$mood = max(15, min(100, $mood));

		$fansAfter = (int) round($fansBefore * (1.0 + ($growth / 100.0)));
		$fansAfter = max(500, $fansAfter);
		$shares = self::evolveShares($row, $result);

		$db->queryUpdate(array(
			'fans_total' => $fansAfter,
			'fan_mood' => $mood,
			'hardcore_pct' => $shares['hardcore_pct'],
			'core_pct' => $shares['core_pct'],
			'family_pct' => $shares['family_pct'],
			'fairweather_pct' => $shares['fairweather_pct'],
			'casual_pct' => $shares['casual_pct'],
			'corporate_pct' => $shares['corporate_pct'],
			'last_growth_pct' => $growth,
			'win_streak' => $streak['win_streak'],
			'loss_streak' => $streak['loss_streak'],
			'win_streak_rewarded' => $streak['win_streak_rewarded'],
			'loss_streak_rewarded' => $streak['loss_streak_rewarded'],
			'updated_ts' => getNowAsTimestamp(),
		), self::TABLE_PROFILE, 'club_id = %d', $clubId);

		if ($fansAfter<$fansBefore) ClubCultureService::enforceCap($db,$clubId,$fansAfter);
		$history = array(
			'club_id' => $clubId,
			'event_ts' => getNowAsTimestamp(),
			'event_key' => 'match_' . $result,
			'fans_before' => $fansBefore,
			'fans_after' => $fansAfter,
			'growth_pct' => $growth,
			'mood_after' => $mood,
		);
		if ($matchRef !== null && self::columnExists($db, self::TABLE_HISTORY, 'event_ref')) $history['event_ref'] = $matchRef;
		self::safeInsertHistory($db, $history);
		try {
			FanCenterService::captureMatch($db,(int)$clubId,(int)($context['opponent_club_id']??0),
				(int)($context['match_id']??0),$isFriendly?'friendly':(string)($context['competition_type']??'league'),$result,$fansBefore,!empty($context['inside_transaction']));
		} catch (Throwable $error) {
			error_log('Fan-Zentrale match snapshot: '.$error->getMessage());
		}
		self::createFanEventNotifications($websoccer, $db, $clubId, $growth, $mood, $result, $context);
	}

	private static function safeInsertHistory(DbConnection $db, array $columns) {
		try {
			$db->queryInsert($columns, self::TABLE_HISTORY);
		} catch (Throwable $e) {
			// Fan history is useful for trend views, but must not block match completion.
			error_log('OpenWebSoccer: fan history insert skipped: ' . $e->getMessage());
		}
	}

	private static function resolveFansTotal(DbConnection $db, $clubId, $profileFans) {
		$profileFans = max(0, (int) $profileFans);
		if ($profileFans > 0) {
			return $profileFans;
		}

		$res = $db->querySelect('st_spiele, strength', 'verein', 'id = %d', (int) $clubId, 1);
		$club = $res->fetch_array();
		$res->free();
		if (!$club) {
			return 0;
		}

		// Keep the fan page consistent with the established office calculation.
		return max(0, ((int) ($club['st_spiele'] ?? 0) * 850) + ((int) ($club['strength'] ?? 0) * 120));
	}

	private static function ensureProfileExists(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$res = $db->querySelect('*', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			if (array_key_exists('fanbase_initialized', $row) && (int) $row['fanbase_initialized'] !== 1) self::initializeFanbase($db, $clubId, false);
			return;
		}
		$seed = self::buildSeedByMarketValue($db, $clubId);
		$hasSquadValue = (int) $seed['market_value'] > 0;
		$columns = array(
			'club_id' => $clubId,
			'fans_total' => $hasSquadValue ? $seed['fans_total'] : 0,
			'fan_mood' => 70,
			'hardcore_pct' => $seed['hardcore_pct'],
			'core_pct' => $seed['core_pct'],
			'family_pct' => $seed['family_pct'],
			'fairweather_pct' => $seed['fairweather_pct'],
			'casual_pct' => $seed['casual_pct'],
			'corporate_pct' => $seed['corporate_pct'],
			'last_growth_pct' => 0,
			'updated_ts' => getNowAsTimestamp(),
		);
		if (self::columnExists($db, self::TABLE_PROFILE, 'fanbase_initialized')) {
			$columns['fanbase_initialized'] = $hasSquadValue ? 1 : 0;
			$columns['fanbase_market_value'] = $seed['market_value'];
			$columns['fanbase_initialized_at'] = $hasSquadValue ? getNowAsTimestamp() : 0;
		}
		$db->queryInsert($columns, self::TABLE_PROFILE);
	}

	private static function buildSeedByMarketValue(DbConnection $db, $clubId) {
		$marketValue = self::getClubSquadMarketValue($db, $clubId);
		$base = self::calculateInitialFanBaseFromMarketValue($marketValue);
		$fans = max(1000, (int) round($base * self::calculateTraditionFactor($db, $clubId)));
		$large = $base >= 65000;
		return array(
			'fans_total' => $fans, 'market_value' => $marketValue,
			'hardcore_pct' => $large ? 12.0 : 17.0, 'core_pct' => $large ? 30.0 : 36.0,
			'family_pct' => 20.0, 'fairweather_pct' => $large ? 22.0 : 11.0,
			'casual_pct' => $large ? 10.0 : 12.0, 'corporate_pct' => $large ? 6.0 : 4.0
		);
	}

	public static function calculateInitialFanBaseFromMarketValue($marketValue) {
		$value = max(0, (int) $marketValue);
		if ($value < 10000000) return 5000;
		if ($value < 25000000) return 8000;
		if ($value < 50000000) return 15000;
		if ($value < 100000000) return 25000;
		if ($value < 200000000) return 40000;
		if ($value < 350000000) return 65000;
		if ($value < 500000000) return 90000;
		if ($value < 750000000) return 130000;
		if ($value < 1000000000) return 180000;
		return 250000;
	}

	public static function getSaturationFactor($fansTotal) {
		$fans = max(0, (int) $fansTotal);
		if ($fans < 25000) return 1.50;
		if ($fans < 75000) return 1.30;
		if ($fans < 150000) return 1.15;
		if ($fans < 300000) return 1.00;
		if ($fans < 500000) return 0.85;
		if ($fans < 750000) return 0.70;
		if ($fans < 1000000) return 0.55;
		return 0.40;
	}

	public static function reinitializeAllFanbases(DbConnection $db) {
		self::ensureSchema($db);
		$result = $db->querySelect('id', 'verein', "COALESCE(nationalteam,0) = 0 AND COALESCE(is_reserve,0) = 0 AND (team_type IS NULL OR team_type = '' OR team_type = 'first')", array(), 10000);
		$count = 0;
		while ($club = $result->fetch_array()) {
			if (self::initializeFanbase($db, (int) $club['id'], false)) $count++;
		}
		$result->free();
		return $count;
	}

	public static function initializeClubFanbaseIfReady(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1 || !self::isEligibleClub($db, $clubId)) return false;
		return self::initializeFanbase($db, $clubId, false);
	}

	private static function initializeFanbase(DbConnection $db, $clubId, $force) {
		$clubId = (int) $clubId;
		if ($clubId < 1 || !self::columnExists($db, self::TABLE_PROFILE, 'fanbase_initialized')) return false;
		$seed = self::buildSeedByMarketValue($db, $clubId);
		// Fresh installs create clubs before players. Initialize only once a real squad exists.
		if ((int) $seed['market_value'] < 1) return false;
		$res = $db->querySelect('*', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
		$current = $res->fetch_array();
		$res->free();
		if ($current && !$force && (int) ($current['fanbase_initialized'] ?? 0) === 1) return false;
		$now = getNowAsTimestamp();
		if ($current) {
			$before = (int) ($current['fans_total'] ?? 0);
			$db->queryUpdate(array(
				'fans_total' => $seed['fans_total'], 'fanbase_initialized' => 1,
				'fanbase_market_value' => $seed['market_value'], 'fanbase_initialized_at' => $now,
				'last_growth_pct' => 0, 'win_streak' => 0, 'loss_streak' => 0,
				'win_streak_rewarded' => 0, 'loss_streak_rewarded' => 0, 'updated_ts' => $now
			), self::TABLE_PROFILE, 'club_id = %d', $clubId);
		} else {
			$before = 0;
			$db->queryInsert(array(
				'club_id' => $clubId, 'fans_total' => $seed['fans_total'], 'fan_mood' => 70,
				'hardcore_pct' => $seed['hardcore_pct'], 'core_pct' => $seed['core_pct'],
				'family_pct' => $seed['family_pct'], 'fairweather_pct' => $seed['fairweather_pct'],
				'casual_pct' => $seed['casual_pct'], 'corporate_pct' => $seed['corporate_pct'],
				'fanbase_initialized' => 1, 'fanbase_market_value' => $seed['market_value'],
				'fanbase_initialized_at' => $now, 'updated_ts' => $now
			), self::TABLE_PROFILE);
		}
		$history = array(
			'club_id' => $clubId, 'event_ts' => $now, 'event_key' => 'fanbase_initialized',
			'fans_before' => $before, 'fans_after' => $seed['fans_total'], 'growth_pct' => 0,
			'mood_after' => $current ? (int) ($current['fan_mood'] ?? 70) : 70
		);
		if (self::columnExists($db, self::TABLE_HISTORY, 'event_ref')) $history['event_ref'] = 'fanbase-v2:' . $clubId;
		self::safeInsertHistory($db, $history);
		return true;
	}

	public static function recordTransferEvent(DbConnection $db, array $payload) {
		$playerId = (int) ($payload['player_id'] ?? 0);
		$isLoan = !empty($payload['is_loan']);
		$playerValue = 0;
		if ($playerId > 0) {
			$res = $db->querySelect('marktwert', 'spieler', 'id = %d', $playerId, 1);
			$row = $res->fetch_array();
			$res->free();
			$playerValue = (int) ($row['marktwert'] ?? 0);
		}
		$buyer = (int) ($payload['buyer_club_id'] ?? 0);
		$seller = (int) ($payload['seller_club_id'] ?? 0);
		$buyerRatio = $buyer > 0 ? $playerValue / max(1, self::getClubSquadMarketValue($db, $buyer)) : 0;
		$sellerRatio = $seller > 0 ? $playerValue / max(1, self::getClubSquadMarketValue($db, $seller) + $playerValue) : 0;
		$arrival = $isLoan ? 0.015 : ($buyerRatio >= 0.25 ? 0.28 : ($buyerRatio >= 0.12 ? 0.12 : 0.025));
		$departure = $isLoan ? -0.01 : ($sellerRatio >= 0.25 ? -0.22 : ($sellerRatio >= 0.12 ? -0.09 : -0.02));
		$ref = 'transfer:' . (int) ($payload['offer_id'] ?? 0) . ':' . $playerId;
		if ($buyer > 0) self::recordEvent($db, $buyer, 'transfer_arrival', $arrival, $arrival >= 0.20 ? 2 : 0, $ref . ':in');
		if ($seller > 0) self::recordEvent($db, $seller, 'transfer_departure', $departure, $departure <= -0.20 ? -2 : 0, $ref . ':out');
	}

	public static function recordTitle(DbConnection $db, $clubId, $titleType, $eventRef, array $context = array()) {
		$clubId = (int) $clubId;
		if ($clubId < 1 || !self::isEligibleClub($db, $clubId)) return false;
		self::ensureProfileExists($db, $clubId);
		if (self::historyEventExists($db, $clubId, $eventRef)) return false;
		$ranges = array(
			'promotion' => array(3.0, 6.0, 8), 'championship' => array(3.0, 5.0, 9),
			'national_cup' => array(2.0, 3.0, 7), 'super_cup' => array(0.5, 1.0, 4),
			'europa_league' => array(4.0, 6.0, 10), 'champions_league' => array(6.0, 9.0, 12),
			'club_world_cup' => array(4.0, 7.0, 10)
		);
		if (!isset($ranges[$titleType])) return false;
		$res = $db->querySelect('fans_total,fan_mood', self::TABLE_PROFILE, 'club_id = %d', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) return false;
		$fansBefore = max(500, (int) $row['fans_total']);
		$base = self::randomFloat($ranges[$titleType][0], $ranges[$titleType][1]);
		$growth = min(14.0, $base * self::titleExpectationFactor($db, $clubId, $fansBefore));
		$fansAfter = (int) round($fansBefore * (1 + $growth / 100));
		$mood = min(100, (int) $row['fan_mood'] + $ranges[$titleType][2]);
		$db->queryUpdate(array('fans_total' => $fansAfter, 'fan_mood' => $mood, 'last_growth_pct' => $growth, 'updated_ts' => getNowAsTimestamp()), self::TABLE_PROFILE, 'club_id = %d', $clubId);
		$history = array('club_id' => $clubId, 'event_ts' => getNowAsTimestamp(), 'event_key' => 'title_' . $titleType, 'fans_before' => $fansBefore, 'fans_after' => $fansAfter, 'growth_pct' => $growth, 'mood_after' => $mood);
		if (self::columnExists($db, self::TABLE_HISTORY, 'event_ref')) $history['event_ref'] = substr((string) $eventRef, 0, 96);
		self::safeInsertHistory($db, $history);
		ClubManagementService::title($db,$clubId,(string)$titleType,(string)$eventRef,$fansBefore,$fansAfter,$mood-(int)$row['fan_mood']);
		$seasonId=in_array($titleType,['championship','promotion'],true)?(int)($context['season_id']??0):0;
		self::sampleCenterEvent($db,$clubId,$seasonId,$fansBefore,2,
			in_array($titleType,['europa_league','champions_league','club_world_cup'],true)?3:0);
		return true;
	}

	public static function handleCompetitionCompletedEvent(DbConnection $db, array $payload) {
		$map = array('cl' => 'champions_league', 'el' => 'europa_league', 'ecl' => 'europa_league', 'sc' => 'super_cup');
		$code = strtolower((string) ($payload['competition_code'] ?? ''));
		if (!isset($map[$code])) return;
		self::recordTitle($db, (int) ($payload['winner_team_id'] ?? 0), $map[$code], 'competition:' . (int) ($payload['season_id'] ?? 0) . ':' . $code, $payload);
	}

	public static function handleSeasonCompletedEvent(DbConnection $db, array $payload) {
		if (!empty($payload['is_reserve_league'])) return;
		$seasonId = (int) ($payload['season_id'] ?? 0);
		if ($seasonId < 1) return;
		$res = $db->querySelect('team_id', 'achievement', 'season_id = %d AND `rank` = 1 ORDER BY id DESC', $seasonId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) self::recordTitle($db, (int) $row['team_id'], 'championship', 'season:' . $seasonId . ':champion', $payload);
		if (!FanCenterService::ready($db)) return;
		$changes=FanCenterService::query($db,"SELECT DISTINCT A.team_id,OldLeague.league_level old_level,NewLeague.league_level new_level
			FROM achievement A JOIN saison S ON S.id=A.season_id JOIN verein V ON V.id=A.team_id
			JOIN liga OldLeague ON OldLeague.id=S.liga_id JOIN liga NewLeague ON NewLeague.id=V.liga_id
			WHERE A.season_id=? AND V.liga_id<>S.liga_id AND OldLeague.land=NewLeague.land",[$seasonId]);
		foreach ($changes as $change) {
			$club=(int)$change['team_id'];
			if ($change['old_level']<$change['new_level']) {
				self::recordEvent($db,$club,'relegation',-1.8,-8,"season:$seasonId:relegation:$club",$seasonId);
			} elseif ($change['old_level']>$change['new_level']) {
				self::recordTitle($db,$club,'promotion',"season:$seasonId:promotion:$club",$payload);
			}
		}
	}

	private static function sampleCenterEvent(DbConnection $db,int $club,int $season,int $before,int $binding,int $reach): void {
		if (!FanCenterService::ready($db)) return;
		try {
			$profile=FanCenterService::profile($db,$club);
			if (!$profile) return;
			if ($binding || $reach) FanCenterService::updateState($db,$club,$profile,$binding,$reach);
			FanCenterService::sample($db,$club,$season?:FanCenterService::currentSeason($db,$club),$profile,$before);
		} catch (Throwable $error) {
			error_log('Fan-Zentrale event snapshot: '.$error->getMessage());
		}
	}

	private static function buildMatchExpectation(DbConnection $db, $clubId, $opponentId) {
		$own = self::getClubStrength($db, $clubId);
		$opponent = self::getClubStrength($db, $opponentId);
		$diff = $opponent - $own;
		if ($diff >= 15) return 'huge_underdog';
		if ($diff >= 6) return 'underdog';
		if ($diff <= -15) return 'huge_favorite';
		if ($diff <= -6) return 'favorite';
		return 'balanced';
	}

	private static function calculateMatchGrowth($result, $expectation) {
		if ($result === 'win') {
			if ($expectation === 'huge_underdog') return self::randomFloat(0.40, 0.70);
			if ($expectation === 'underdog') return self::randomFloat(0.20, 0.40);
			if ($expectation === 'favorite' || $expectation === 'huge_favorite') return self::randomFloat(0.03, 0.08);
			return self::randomFloat(0.08, 0.18);
		}
		if ($result === 'loss') {
			if ($expectation === 'huge_favorite') return self::randomFloat(-0.50, -0.25);
			if ($expectation === 'favorite') return self::randomFloat(-0.18, -0.08);
			if ($expectation === 'underdog' || $expectation === 'huge_underdog') return self::randomFloat(-0.08, -0.03);
			return self::randomFloat(-0.18, -0.08);
		}
		if ($expectation === 'huge_underdog' || $expectation === 'underdog') return self::randomFloat(0.01, 0.05);
		if ($expectation === 'huge_favorite' || $expectation === 'favorite') return self::randomFloat(-0.05, -0.01);
		return self::randomFloat(-0.03, 0.03);
	}

	private static function calculateMatchMoodDelta($result, $expectation) {
		if ($result === 'win') return ($expectation === 'underdog' || $expectation === 'huge_underdog') ? 3 : 1;
		if ($result === 'loss') return ($expectation === 'favorite' || $expectation === 'huge_favorite') ? -3 : -1;
		return ($expectation === 'underdog' || $expectation === 'huge_underdog') ? 1 : 0;
	}

	private static function competitionMultiplier(array $context) {
		$type = strtolower((string) ($context['competition_type'] ?? 'league'));
		$name = strtolower((string) ($context['competition_name'] ?? ''));
		if ($type === 'friendly') return 0.10;
		if (strpos($name, 'champions') !== false || $type === 'champions_league') return 1.50;
		if (strpos($name, 'europa') !== false || $type === 'europa_league') return 1.30;
		if ($type === 'cup') return 1.15;
		return 1.00;
	}

	private static function advanceStreaks(array $row, $result) {
		$win = (int) ($row['win_streak'] ?? 0);
		$loss = (int) ($row['loss_streak'] ?? 0);
		$winRewarded = (int) ($row['win_streak_rewarded'] ?? 0);
		$lossRewarded = (int) ($row['loss_streak_rewarded'] ?? 0);
		$bonus = 0.0;
		$mood = 0;
		if ($result === 'win') {
			$win++; $loss = 0; $lossRewarded = 0;
			foreach (array(5 => 0.25, 8 => 0.50, 10 => 0.75, 15 => 1.25, 20 => 2.00) as $threshold => $value) {
				if ($win >= $threshold && $winRewarded < $threshold) { $bonus += $value; $winRewarded = $threshold; $mood += 1; }
			}
		} elseif ($result === 'loss') {
			$loss++; $win = 0; $winRewarded = 0;
			foreach (array(5 => -0.15, 8 => -0.30, 10 => -0.50) as $threshold => $value) {
				if ($loss >= $threshold && $lossRewarded < $threshold) { $bonus += $value; $lossRewarded = $threshold; $mood -= 1; }
			}
		} else {
			$win = 0; $loss = 0; $winRewarded = 0; $lossRewarded = 0;
		}
		return array('win_streak' => $win, 'loss_streak' => $loss, 'win_streak_rewarded' => $winRewarded, 'loss_streak_rewarded' => $lossRewarded, 'growth_bonus' => $bonus, 'mood_delta' => $mood);
	}

	private static function getClubSquadMarketValue(DbConnection $db, $clubId) {
		$res = $db->querySelect('COALESCE(SUM(marktwert),0) AS value', 'spieler', "verein_id = %d AND status = '1'", (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return max(0, (int) ($row['value'] ?? 0));
	}

	private static function getClubStrength(DbConnection $db, $clubId) {
		if ((int) $clubId < 1) return 50;
		$res = $db->querySelect('strength', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['strength'] ?? 50);
	}

	private static function calculateTraditionFactor(DbConnection $db, $clubId) {
		$score = 0.0;
		if (self::tableExists($db, 'achievement')) {
			$r = @$db->connection->query('SELECT COUNT(*) AS c FROM `achievement` WHERE `team_id`=' . (int) $clubId . ' AND `rank`=1');
			$row = $r ? $r->fetch_assoc() : null; if ($r) $r->free();
			$score += (int) ($row['c'] ?? 0) * 0.035;
		}
		if (self::tableExists($db, 'cup')) {
			$r = @$db->connection->query('SELECT COUNT(*) AS c FROM `cup` WHERE `winner_id`=' . (int) $clubId);
			$row = $r ? $r->fetch_assoc() : null; if ($r) $r->free();
			$score += (int) ($row['c'] ?? 0) * 0.025;
		}
		if (self::tableExists($db, 'international_competition_archive')) {
			$r = @$db->connection->query('SELECT COUNT(*) AS c FROM `international_competition_archive` WHERE `winner_team_id`=' . (int) $clubId);
			$row = $r ? $r->fetch_assoc() : null; if ($r) $r->free();
			$score += (int) ($row['c'] ?? 0) * 0.05;
		}
		return min(1.60, 1.0 + $score);
	}

	private static function titleExpectationFactor(DbConnection $db, $clubId, $fans) {
		$value = self::getClubSquadMarketValue($db, $clubId);
		if ($value < 15000000 && $fans < 50000) return 2.0;
		if ($value < 50000000 && $fans < 150000) return 1.6;
		if ($value < 150000000) return 1.35;
		if ($value < 350000000) return 1.15;
		if ($value < 750000000) return 0.95;
		return 0.80;
	}

	private static function historyEventExists(DbConnection $db, $clubId, $eventRef) {
		if (!self::columnExists($db, self::TABLE_HISTORY, 'event_ref')) return false;
		$res = $db->querySelect('id', self::TABLE_HISTORY, "club_id = %d AND event_ref = '%s'", array((int) $clubId, (string) $eventRef), 1);
		$row = $res->fetch_array();
		$res->free();
		return (bool) $row;
	}

	private static function tableExists(DbConnection $db, $table) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		$exists = $r && $r->num_rows > 0; if ($r) $r->free();
		return $exists;
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$r = @$db->connection->query("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = $r && $r->num_rows > 0; if ($r) $r->free();
		return $exists;
	}

	private static function buildTypePayload($fansTotal, array $row) {
		$map = array(
			'hardcore' => array('label' => 'Hardcore-Fans', 'pct' => (float) ($row['hardcore_pct'] ?? 15.0)),
			'core' => array('label' => 'Stammfans', 'pct' => (float) ($row['core_pct'] ?? 35.0)),
			'family' => array('label' => 'Familien-Fans', 'pct' => (float) ($row['family_pct'] ?? 20.0)),
			'fairweather' => array('label' => 'Erfolgsfans', 'pct' => (float) ($row['fairweather_pct'] ?? 15.0)),
			'casual' => array('label' => 'Gelegenheitsfans', 'pct' => (float) ($row['casual_pct'] ?? 10.0)),
			'corporate' => array('label' => 'Corporate/VIP', 'pct' => (float) ($row['corporate_pct'] ?? 5.0)),
		);
		foreach ($map as $k => $item) {
			$map[$k]['count'] = (int) round($fansTotal * ($item['pct'] / 100.0));
		}
		return $map;
	}

	private static function computeAttendanceForecast(DbConnection $db, $clubId, $fansTotal, $mood, array $types, array $nextHome) {
		// Use unified price-elastic calculation from SimulationAudienceCalculator
		if (class_exists('SimulationAudienceCalculator') && !empty($nextHome['capacity']) && $nextHome['capacity'] > 0) {
			// Get team/stadium data with context-specific prices
			$cols = array(
				'V.preis_liga_stehen' => 'preis_liga_stehen',
				'V.preis_liga_sitz' => 'preis_liga_sitz',
				'V.preis_liga_haupt_stehen' => 'preis_liga_haupt_stehen',
				'V.preis_liga_haupt_sitze' => 'preis_liga_haupt_sitze',
				'V.preis_liga_vip' => 'preis_liga_vip',
				'V.preis_liga_gast' => 'preis_liga_gast',
				'V.preis_pokal_stehen' => 'preis_pokal_stehen',
				'V.preis_pokal_sitz' => 'preis_pokal_sitz',
				'V.preis_pokal_haupt_stehen' => 'preis_pokal_haupt_stehen',
				'V.preis_pokal_haupt_sitze' => 'preis_pokal_haupt_sitze',
				'V.preis_pokal_vip' => 'preis_pokal_vip',
				'V.preis_pokal_gast' => 'preis_pokal_gast',
				'V.preis_int_stehen' => 'preis_int_stehen',
				'V.preis_int_sitz' => 'preis_int_sitz',
				'V.preis_int_haupt_stehen' => 'preis_int_haupt_stehen',
				'V.preis_int_haupt_sitze' => 'preis_int_haupt_sitze',
				'V.preis_int_vip' => 'preis_int_vip',
				'V.preis_int_gast' => 'preis_int_gast',
				'V.preis_fre_stehen' => 'preis_fre_stehen',
				'V.preis_fre_sitz' => 'preis_fre_sitz',
				'V.preis_fre_haupt_stehen' => 'preis_fre_haupt_stehen',
				'V.preis_fre_haupt_sitze' => 'preis_fre_haupt_sitze',
				'V.preis_fre_vip' => 'preis_fre_vip',
				'V.preis_fre_gast' => 'preis_fre_gast',
				'S.p_steh' => 'p_steh',
				'S.p_sitz' => 'p_sitz',
				'S.p_haupt_steh' => 'p_haupt_steh',
				'S.p_haupt_sitz' => 'p_haupt_sitz',
				'S.p_vip' => 'p_vip',
				'S.level_videowall' => 'level_videowall',
				'S.level_seatsquality' => 'level_seatsquality',
				'S.level_vipquality' => 'level_vipquality',
				'L.preis_steh' => 'avg_price_stands',
				'L.preis_sitz' => 'avg_price_seats',
				'L.preis_vip' => 'avg_price_vip',
				'L.p_steh' => 'avg_sales_stands',
				'L.p_sitz' => 'avg_sales_seats',
				'L.p_haupt_steh' => 'avg_sales_stands_grand',
				'L.p_haupt_sitz' => 'avg_sales_seats_grand',
				'L.p_vip' => 'avg_sales_vip',
				'U.fanbeliebtheit' => 'popularity',
			);
			$r = $db->querySelect(
				$cols,
				'verein AS V INNER JOIN stadion AS S ON S.id = V.stadion_id INNER JOIN liga AS L ON L.id = V.liga_id LEFT JOIN user AS U ON U.id = V.user_id',
				'V.id = %d',
				$clubId,
				1
			);
			$row = $r->fetch_array();
			$r->free();
			
			if ($row) {
				// Determine match context based on next home match
				$ctx = 'league'; // Default to league
				// Get match type from next home match if available
				$matchInfo = self::getNextHomeMatchInfo($db, $clubId);
				if (!empty($matchInfo['match_type'])) {
					$mType = (string) $matchInfo['match_type'];
					if ($mType === 'friendly') $ctx = 'friendly';
					elseif ($mType === 'cup') {
						$cup = strtolower(trim((string) ($matchInfo['cup_name'] ?? '')));
						$cl = strtolower(trim((string) getConfig('intcomp_cl_name', 'Champions League')));
						$el = strtolower(trim((string) getConfig('intcomp_el_name', 'Europa League')));
						$sc = strtolower(trim((string) getConfig('intcomp_supercup_name', 'Super Cup')));
						$ctx = ($cup === $cl || $cup === $el || $cup === $sc) ? 'international' : 'cup';
					}
				}
				
				// Build capacities array
				$capacities = array(
					'stands' => (int) ($row['p_steh'] ?? 0),
					'seats' => (int) ($row['p_sitz'] ?? 0),
					'stands_grand' => (int) ($row['p_haupt_steh'] ?? 0),
					'seats_grand' => (int) ($row['p_haupt_sitz'] ?? 0),
					'vip' => (int) ($row['p_vip'] ?? 0),
				);
				
				// Build home info array
				$homeInfo = array(
					'popularity' => max(10, min(100, (int) ($row['popularity'] ?? 50))),
					'avg_price_stands' => (float) ($row['avg_price_stands'] ?? 15.0),
					'avg_price_seats' => (float) ($row['avg_price_seats'] ?? 25.0),
					'avg_price_vip' => (float) ($row['avg_price_vip'] ?? 100.0),
					'avg_sales_stands' => (float) ($row['avg_sales_stands'] ?? 65.0),
					'avg_sales_seats' => (float) ($row['avg_sales_seats'] ?? 60.0),
					'avg_sales_stands_grand' => (float) ($row['avg_sales_stands_grand'] ?? 58.0),
					'avg_sales_seats_grand' => (float) ($row['avg_sales_seats_grand'] ?? 56.0),
					'avg_sales_vip' => (float) ($row['avg_sales_vip'] ?? 52.0),
					'level_videowall' => (int) ($row['level_videowall'] ?? 3),
					'level_seatsquality' => (int) ($row['level_seatsquality'] ?? 3),
					'level_vipquality' => (int) ($row['level_vipquality'] ?? 3),
					'preis_liga_stehen' => (int) ($row['preis_liga_stehen'] ?? 10),
					'preis_liga_sitz' => (int) ($row['preis_liga_sitz'] ?? 20),
					'preis_liga_haupt_stehen' => (int) ($row['preis_liga_haupt_stehen'] ?? 12),
					'preis_liga_haupt_sitze' => (int) ($row['preis_liga_haupt_sitze'] ?? 24),
					'preis_liga_vip' => (int) ($row['preis_liga_vip'] ?? 100),
					'preis_liga_gast' => (int) ($row['preis_liga_gast'] ?? 10),
					'preis_pokal_stehen' => (int) ($row['preis_pokal_stehen'] ?? 11),
					'preis_pokal_sitz' => (int) ($row['preis_pokal_sitz'] ?? 22),
					'preis_pokal_haupt_stehen' => (int) ($row['preis_pokal_haupt_stehen'] ?? 13),
					'preis_pokal_haupt_sitze' => (int) ($row['preis_pokal_haupt_sitze'] ?? 26),
					'preis_pokal_vip' => (int) ($row['preis_pokal_vip'] ?? 110),
					'preis_pokal_gast' => (int) ($row['preis_pokal_gast'] ?? 11),
					'preis_int_stehen' => (int) ($row['preis_int_stehen'] ?? 14),
					'preis_int_sitz' => (int) ($row['preis_int_sitz'] ?? 30),
					'preis_int_haupt_stehen' => (int) ($row['preis_int_haupt_stehen'] ?? 18),
					'preis_int_haupt_sitze' => (int) ($row['preis_int_haupt_sitze'] ?? 36),
					'preis_int_vip' => (int) ($row['preis_int_vip'] ?? 150),
					'preis_int_gast' => (int) ($row['preis_int_gast'] ?? 14),
					'preis_fre_stehen' => (int) ($row['preis_fre_stehen'] ?? 8),
					'preis_fre_sitz' => (int) ($row['preis_fre_sitz'] ?? 16),
					'preis_fre_haupt_stehen' => (int) ($row['preis_fre_haupt_stehen'] ?? 10),
					'preis_fre_haupt_sitze' => (int) ($row['preis_fre_haupt_sitze'] ?? 20),
					'preis_fre_vip' => (int) ($row['preis_fre_vip'] ?? 80),
					'preis_fre_gast' => (int) ($row['preis_fre_gast'] ?? 8),
				);
				
				// Build options
				$options = array(
					'is_attractive' => !empty($nextHome['is_derby']) || !empty($nextHome['is_topmatch']),
					'demand_multiplier' => (!empty($nextHome['is_derby']) ? 0.20 : 0.0) + (!empty($nextHome['is_topmatch']) ? 0.30 : 0.0),
				);
				
				// Use unified calculation
				$result = SimulationAudienceCalculator::computeAudiencePrediction($homeInfo, $ctx, $capacities, $options);
				
				return array(
					'expected' => $result['audience'],
					'capacity' => $nextHome['capacity'],
					'utilization_pct' => $result['occupancy_pct'],
					'is_derby' => !empty($nextHome['is_derby']),
					'is_topmatch' => !empty($nextHome['is_topmatch']),
					'revenue_estimate' => $result['revenue'],
				);
			}
		}
		
		// Fallback to original calculation if unified method not available
		$formFactor = max(0.45, min(1.05, 0.55 + ($mood / 200.0)));
		$hypeFactor = max(0.45, min(1.10, 0.55 + (self::computeActivityBoost($db, $clubId) / 4.0)));
		$base = 0.0;
		$base += $types['hardcore']['count'] * 0.90;
		$base += $types['core']['count'] * 0.80;
		$base += $types['family']['count'] * 0.60;
		$base += $types['fairweather']['count'] * $formFactor;
		$base += $types['casual']['count'] * $hypeFactor;
		$base += $types['corporate']['count'] * 0.95;
		$bonus = 1.0;
		if (!empty($nextHome['is_derby'])) {
			$bonus += 0.20;
		}
		if (!empty($nextHome['is_topmatch'])) {
			$bonus += 0.30;
		}
		$expected = (int) round($base * $bonus);
		$capacity = (int) ($nextHome['capacity'] ?? 0);
		if ($capacity > 0) {
			$expected = min($expected, $capacity);
		}
		$expected = $capacity > 0 ? max(0, $expected) : 0;
		$utilization = ($capacity > 0) ? min(100.0, round(($expected * 100.0) / $capacity, 1)) : 0.0;
		return array(
			'expected' => $expected,
			'capacity' => $capacity,
			'utilization_pct' => $utilization,
			'is_derby' => !empty($nextHome['is_derby']),
			'is_topmatch' => !empty($nextHome['is_topmatch']),
		);
	}

	private static function getNextHomeMatchInfo(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$from = "spiel AS M INNER JOIN verein AS OPP ON OPP.id = M.gast_verein LEFT JOIN verein AS HOME ON HOME.id = M.home_verein LEFT JOIN stadion AS S ON S.id = HOME.stadion_id";
		$cols = array(
			'M.id' => 'match_id',
			'M.home_verein' => 'home_id',
			'M.gast_verein' => 'guest_id',
			'OPP.strength' => 'opp_strength',
			'HOME.strength' => 'home_strength',
			'S.p_steh + S.p_sitz + S.p_haupt_steh + S.p_haupt_sitz + S.p_vip' => 'capacity',
		);
		$res = $db->querySelect($cols, $from, "M.berechnet != '1' AND M.home_verein = %d AND M.datum >= %d ORDER BY M.datum ASC", array($clubId, getNowAsTimestamp()), 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return array('capacity' => 0, 'is_derby' => false, 'is_topmatch' => false);
		}
		$isDerby = class_exists('ClubRelationsService') && self::tableExists($db,ClubRelationsService::T_REL)
			&& ClubRelationsService::isAcceptedDerbyBetween($db, $clubId, (int) ($row['guest_id'] ?? 0));
		$isTopMatch = ((int) ($row['home_strength'] ?? 0) >= 70 && (int) ($row['opp_strength'] ?? 0) >= 70);
		return array(
			'capacity' => (int) ($row['capacity'] ?? 0),
			'is_derby' => $isDerby,
			'is_topmatch' => $isTopMatch,
		);
	}

	private static function buildExpectations(DbConnection $db, $clubId, $mood, array $attendance) {
		$out = array();
		$rank = self::getTableRank($db, (int) $clubId);
		$res = $db->querySelect('liga_id, finanz_budget', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		$leagueId = (int) ($row['liga_id'] ?? 0);
		$budget = (int) ($row['finanz_budget'] ?? 0);
		$leagueSize = 18;
		if ($leagueId > 0) {
			$r2 = $db->querySelect('COUNT(*) AS hits', 'verein', "liga_id = %d AND nationalteam = '0' AND team_type = 'first' AND is_reserve != 1", $leagueId, 1);
			$d2 = $r2->fetch_array();
			$r2->free();
			$leagueSize = max(8, (int) ($d2['hits'] ?? 18));
		}

		$titleZone = max(1, (int) ceil($leagueSize * 0.11));
		$intlZone = max(3, (int) ceil($leagueSize * 0.28));
		$relegationZoneStart = max(2, $leagueSize - max(2, (int) ceil($leagueSize * 0.17)) + 1);

		if ($rank === 1) {
			$out[] = array('priority' => 'high', 'status' => 'fulfilled', 'text' => 'Tabellenführung verteidigen');
		} elseif ($rank > 1 && $rank <= $titleZone) {
			$out[] = array('priority' => 'high', 'status' => 'on_track', 'text' => 'Titelrennen offen halten');
		} elseif ($rank > $titleZone && $rank <= $intlZone) {
			$out[] = array('priority' => 'high', 'status' => 'on_track', 'text' => 'Top ' . $intlZone . ' der Liga erreichen');
		} elseif ($rank >= $relegationZoneStart) {
			$out[] = array('priority' => 'high', 'status' => 'at_risk', 'text' => 'Klassenerhalt sichern');
		} else {
			$out[] = array('priority' => 'medium', 'status' => ($rank > 0 && $rank <= (int) ceil($leagueSize / 2)) ? 'on_track' : 'at_risk', 'text' => 'Obere Tabellenhälfte erreichen');
		}

		$derbyCount = self::countAcceptedDerbies($db, (int) $clubId);
		if ($derbyCount > 0) {
			$out[] = array('priority' => 'medium', 'status' => 'on_track', 'text' => 'Im nächsten Derby überzeugen');
		}
		$out[] = array('priority' => 'medium', 'status' => $mood >= 70 ? 'on_track' : ($mood >= 50 ? 'at_risk' : 'missed'), 'text' => 'Attraktiven Fußball zeigen');
		$utilization = (float) ($attendance['utilization_pct'] ?? 0);
		$out[] = array('priority' => 'medium', 'status' => $utilization >= 90 ? 'fulfilled' : ($utilization >= 70 ? 'on_track' : ($utilization >= 50 ? 'at_risk' : 'missed')), 'text' => 'Stadion regelmäßig gut auslasten');
		if ($budget < 0) {
			$out[] = array('priority' => 'high', 'status' => 'at_risk', 'text' => 'Finanzen stabilisieren');
		}
		return array_slice($out, 0, 5);
	}

	private static function getGrowthForPeriod(DbConnection $db, $clubId, $days, $fallback) {
		$res = $db->querySelect(array('fans_before', 'fans_after'), self::TABLE_HISTORY, 'club_id = %d AND event_ts >= %d ORDER BY event_ts ASC', array((int) $clubId, getNowAsTimestamp() - ((int) $days * 86400)), 50);
		$first = null; $last = null;
		while ($row = $res->fetch_array()) { if ($first === null) $first = $row; $last = $row; }
		$res->free();
		if ($first === null || $last === null || (int) $first['fans_before'] < 1) return (float) $fallback;
		return round((((int) $last['fans_after'] - (int) $first['fans_before']) / (int) $first['fans_before']) * 100, 2);
	}

	private static function getRecentTrend(DbConnection $db, $clubId, $limit) {
		$clubId = (int) $clubId;
		$limit = max(3, min(20, (int) $limit));
		$res = $db->querySelect(
			array('event_ts', 'fans_before', 'fans_after', 'growth_pct', 'mood_after', 'event_key'),
			self::TABLE_HISTORY,
			'club_id = %d ORDER BY event_ts DESC',
			$clubId,
			$limit
		);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$row['fan_delta'] = (int) $row['fans_after'] - (int) $row['fans_before'];
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	private static function countAcceptedDerbies(DbConnection $db, $clubId) {
		if (!class_exists('ClubRelationsService') || !self::tableExists($db,ClubRelationsService::T_REL)) {
			return 0;
		}
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			ClubRelationsService::T_REL,
			"(club_a_id = %d OR club_b_id = %d) AND relation_type = '%s' AND status = '%s'",
			array((int) $clubId, (int) $clubId, ClubRelationsService::TYPE_DERBY, ClubRelationsService::STATUS_ACCEPTED),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['hits'] ?? 0);
	}

	private static function evolveShares(array $row, $result) {
		$shares = array(
			'hardcore_pct' => (float) ($row['hardcore_pct'] ?? 15.0),
			'core_pct' => (float) ($row['core_pct'] ?? 35.0),
			'family_pct' => (float) ($row['family_pct'] ?? 20.0),
			'fairweather_pct' => (float) ($row['fairweather_pct'] ?? 15.0),
			'casual_pct' => (float) ($row['casual_pct'] ?? 10.0),
			'corporate_pct' => (float) ($row['corporate_pct'] ?? 5.0),
		);
		if ($result === 'win') {
			$shares['fairweather_pct'] += 0.25;
			$shares['casual_pct'] += 0.10;
			$shares['hardcore_pct'] -= 0.05;
		} elseif ($result === 'loss') {
			$shares['fairweather_pct'] -= 0.35;
			$shares['hardcore_pct'] += 0.12;
			$shares['core_pct'] += 0.06;
		}
		$shares['casual_pct'] += self::randomFloat(-0.08, 0.08);
		foreach ($shares as $k => $v) {
			$shares[$k] = max(2.0, min(60.0, $v));
		}
		$sum = array_sum($shares);
		if ($sum <= 0.01) {
			$sum = 1.0;
		}
		foreach ($shares as $k => $v) {
			$shares[$k] = round(($v * 100.0) / $sum, 2);
		}
		return $shares;
	}

	private static function computeActivityBoost(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$ts = getNowAsTimestamp() - (7 * 24 * 3600);
		$transferBoost = 0.0;
		$res = $db->querySelect('COUNT(*) AS hits', 'transfer', '(seller_club_id = %d OR buyer_club_id = %d) AND datum >= %d', array($clubId, $clubId, $ts), 1);
		$row = $res->fetch_array();
		$res->free();
		$transferBoost += min(0.40, ((int) ($row['hits'] ?? 0)) * 0.05);
		$newsBoost = 0.0;
		$res = $db->querySelect('COUNT(*) AS hits', 'club_news', 'verein_id = %d AND created_at >= %d', array($clubId, $ts), 1);
		$row = $res->fetch_array();
		$res->free();
		$newsBoost += min(0.30, ((int) ($row['hits'] ?? 0)) * 0.03);
		return $transferBoost + $newsBoost;
	}

	private static function computeFinanceOutlook($fansTotal, $mood, array $types, array $attendance) {
		$expectedAttendance = (int) ($attendance['expected'] ?? 0);
		$moodFactor = max(0.70, min(1.20, 0.75 + ((int) $mood / 200.0)));
		
		// Use actual ticket revenue from unified calculation if available
		if (!empty($attendance['revenue_estimate'])) {
			$ticketBase = (int) round($attendance['revenue_estimate'] * $moodFactor);
		} else {
			// Fallback to fixed 12€ if unified calculation not available
			$ticketBase = (int) round($expectedAttendance * 12 * $moodFactor);
		}
		
		$merchBase = (int) round((($types['casual']['count'] ?? 0) * 1.8 + ($types['fairweather']['count'] ?? 0) * 1.2 + ($types['core']['count'] ?? 0) * 0.9) * $moodFactor);
		$corporateRevenue = (int) round(($types['corporate']['count'] ?? 0) * 6.5);
		$tvValueIndex = (int) round(($fansTotal / 1000.0) * (0.45 + ((int) $mood / 200.0)));
		$tvMediaValue = (int) round($fansTotal * (55 + $mood) * 42);
		$sponsorScore = max(0, min(100, (int) round(($mood * 0.55) + (min(100, $fansTotal / 1000) * 0.45))));
		return array(
			'ticket_income_est' => max(0, $ticketBase),
			'merch_income_est' => max(0, $merchBase),
			'corporate_income_est' => max(0, $corporateRevenue),
			'tv_value_index' => max(0, $tvValueIndex),
			'tv_media_value_est' => max(0, $tvMediaValue),
			'sponsor_score' => $sponsorScore,
			'sponsor_label' => $sponsorScore >= 80 ? 'Sehr hoch' : ($sponsorScore >= 60 ? 'Hoch' : ($sponsorScore >= 40 ? 'Mittel' : 'Niedrig')),
		);
	}

	private static function createFanEventNotifications(WebSoccer $websoccer, DbConnection $db, $clubId, $growth, $mood, $result, array $context) {
		if (!class_exists('NotificationsDataService')) {
			return;
		}
		$res = $db->querySelect('user_id, name', 'verein', 'id = %d', (int) $clubId, 1);
		$club = $res->fetch_array();
		$res->free();
		$userId = (int) ($club['user_id'] ?? 0);
		if ($userId < 1) {
			return;
		}
		$clubName = (string) ($club['name'] ?? ('#' . (int) $clubId));

		$ruleUp = self::getRule($db, 'growth_up', 1.20, 24, 1);
		if ((int) $ruleUp['enabled'] === 1 && (float) $growth >= (float) $ruleUp['threshold_value']
			&& self::canSendFanNotification($db, $userId, 'faneco_notify_growth_up', $clubId, (int) $ruleUp['cooldown_hours'])) {
			NotificationsDataService::createNotification(
				$websoccer, $db, $userId, 'faneco_notify_growth_up',
				array('club' => $clubName, 'growth' => number_format((float) $growth, 2, ',', '.')),
				'faneco', 'fan-ecosystem', null, (int) $clubId
			);
		}
		$ruleDown = self::getRule($db, 'growth_down', 1.20, 24, 1);
		if ((int) $ruleDown['enabled'] === 1 && (float) $growth <= (0 - (float) $ruleDown['threshold_value'])
			&& self::canSendFanNotification($db, $userId, 'faneco_notify_growth_down', $clubId, (int) $ruleDown['cooldown_hours'])) {
			NotificationsDataService::createNotification(
				$websoccer, $db, $userId, 'faneco_notify_growth_down',
				array('club' => $clubName, 'growth' => number_format(abs((float) $growth), 2, ',', '.')),
				'faneco', 'fan-ecosystem', null, (int) $clubId
			);
		}
		$ruleMood = self::getRule($db, 'low_mood', 40, 48, 1);
		if ((int) $ruleMood['enabled'] === 1 && (int) $mood <= (int) $ruleMood['threshold_value']
			&& self::canSendFanNotification($db, $userId, 'faneco_notify_low_mood', $clubId, (int) $ruleMood['cooldown_hours'])) {
			NotificationsDataService::createNotification(
				$websoccer, $db, $userId, 'faneco_notify_low_mood',
				array('club' => $clubName, 'mood' => (int) $mood),
				'faneco', 'fan-ecosystem', null, (int) $clubId
			);
		}

		$ruleDerby = self::getRule($db, 'derby_event', 0, 36, 1);
		if ((int) $ruleDerby['enabled'] === 1 && !empty($context['is_derby'])) {
			if ($result === 'win' && self::canSendFanNotification($db, $userId, 'faneco_notify_derby_win', $clubId, (int) $ruleDerby['cooldown_hours'])) {
				NotificationsDataService::createNotification(
					$websoccer, $db, $userId, 'faneco_notify_derby_win',
					array('club' => $clubName), 'faneco', 'fan-ecosystem', null, (int) $clubId
				);
			} elseif ($result === 'loss' && self::canSendFanNotification($db, $userId, 'faneco_notify_derby_loss', $clubId, (int) $ruleDerby['cooldown_hours'])) {
				NotificationsDataService::createNotification(
					$websoccer, $db, $userId, 'faneco_notify_derby_loss',
					array('club' => $clubName), 'faneco', 'fan-ecosystem', null, (int) $clubId
				);
			}
		}

		$ruleTitle = self::getRule($db, 'title_race_win', 0, 36, 1);
		if ((int) $ruleTitle['enabled'] === 1 && !empty($context['title_race']) && $result === 'win'
			&& self::canSendFanNotification($db, $userId, 'faneco_notify_title_race_win', $clubId, (int) $ruleTitle['cooldown_hours'])) {
			NotificationsDataService::createNotification(
				$websoccer, $db, $userId, 'faneco_notify_title_race_win',
				array('club' => $clubName), 'faneco', 'fan-ecosystem', null, (int) $clubId
			);
		}
	}

	private static function canSendFanNotification(DbConnection $db, $userId, $messageKey, $clubId, $cooldownHours) {
		$minTs = getNowAsTimestamp() - (max(1, (int) $cooldownHours) * 3600);
		$res = $db->querySelect(
			'id',
			'notification',
			"user_id = %d AND team_id = %d AND message_key = '%s' AND eventdate >= %d",
			array((int) $userId, (int) $clubId, (string) $messageKey, (int) $minTs),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return !$row;
	}

	private static function seedRules(DbConnection $db) {
		self::upsertRule($db, 'growth_up', 1.20, 24, 1);
		self::upsertRule($db, 'growth_down', 1.20, 24, 1);
		self::upsertRule($db, 'low_mood', 40, 48, 1);
		self::upsertRule($db, 'derby_event', 0, 36, 1);
		self::upsertRule($db, 'title_race_win', 0, 36, 1);
	}

	private static function getRule(DbConnection $db, $eventKey, $defaultThreshold, $defaultCooldown, $defaultEnabled) {
		$res = $db->querySelect('*', self::TABLE_RULE, "event_key = '%s'", (string) $eventKey, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return array(
				'event_key' => (string) $eventKey,
				'threshold_value' => (float) $defaultThreshold,
				'cooldown_hours' => (int) $defaultCooldown,
				'enabled' => (int) $defaultEnabled,
			);
		}
		return $row;
	}

	public static function getRules(DbConnection $db) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', self::TABLE_RULE, '1=1 ORDER BY event_key ASC', array(), 100);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function upsertRule(DbConnection $db, $eventKey, $thresholdValue, $cooldownHours, $enabled) {
		$eventKey = trim((string) $eventKey);
		if (!strlen($eventKey)) {
			return;
		}
		$thresholdValue = (float) $thresholdValue;
		$cooldownHours = max(1, min(24 * 90, (int) $cooldownHours));
		$enabled = ((int) $enabled > 0) ? 1 : 0;
		$res = $db->querySelect('event_key', self::TABLE_RULE, "event_key = '%s'", $eventKey, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			$db->queryUpdate(
				array('threshold_value' => $thresholdValue, 'cooldown_hours' => $cooldownHours, 'enabled' => $enabled),
				self::TABLE_RULE,
				"event_key = '%s'",
				$eventKey
			);
		} else {
			$db->queryInsert(
				array('event_key' => $eventKey, 'threshold_value' => $thresholdValue, 'cooldown_hours' => $cooldownHours, 'enabled' => $enabled),
				self::TABLE_RULE
			);
		}
	}

	private static function getTableRank(DbConnection $db, $clubId) {
		$subQuery = '(SELECT COUNT(*) FROM verein AS T2 WHERE'
			. ' T2.liga_id = T1.liga_id'
			. ' AND (T2.sa_punkte > T1.sa_punkte'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) > (T1.sa_tore - T1.sa_gegentore)'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege > T1.sa_siege'
			. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege = T1.sa_siege AND T2.sa_tore > T1.sa_tore))';
		$res = $db->querySelect($subQuery . ' + 1 AS RNK', 'verein AS T1', 'T1.id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['RNK'] ?? 0);
	}

	private static function isEligibleClub(DbConnection $db, $clubId) {
		$res = $db->querySelect('nationalteam, team_type, is_reserve', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return false;
		}
		return ((string) ($row['nationalteam'] ?? '0') === '0'
			&& (string) ($row['team_type'] ?? '') === 'first'
			&& (int) ($row['is_reserve'] ?? 0) !== 1);
	}

	private static function randomFloat($min, $max) {
		$min = (float) $min;
		$max = (float) $max;
		if ($max <= $min) {
			return $min;
		}
		$ratio = mt_rand(0, 10000) / 10000.0;
		return $min + (($max - $min) * $ratio);
	}
}

?>
