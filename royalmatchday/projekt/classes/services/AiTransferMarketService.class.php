<?php
/**
 * KI-Transfermarkt Phase 1: Kaderanalyse, Ziele, Gebote (Transferliste + Direktangebote an User/KI).
 */
class AiTransferMarketService {
	private static $_aiSystemUserId = null;

	public static function aiSystemUserId(DbConnection $db) {
		return self::_resolveAiSystemUserId($db);
	}

	private static function _resolveAiSystemUserId(DbConnection $db) {
		if (self::$_aiSystemUserId !== null) {
			return (int) self::$_aiSystemUserId;
		}
		$uid = (int) getConfig('ai_transfer_system_user_id', 0);
		if ($uid > 0) {
			$check = @$db->connection->query('SELECT id FROM `user` WHERE id = ' . $uid . ' LIMIT 1');
			if ($check && $check->num_rows > 0) {
				$check->free();
				self::$_aiSystemUserId = $uid;
				return $uid;
			}
			if ($check) {
				$check->free();
			}
		}
		$q = @$db->connection->query("SELECT id FROM `user` WHERE LOWER(nick) IN ('ki','ai','system','bot') ORDER BY id ASC LIMIT 1");
		if ($q) {
			$row = $q->fetch_array();
			$q->free();
			$uid = (int) ($row['id'] ?? 0);
		}
		if ($uid < 1) {
			$q = @$db->connection->query("SELECT id FROM `user` ORDER BY id ASC LIMIT 1");
			if ($q) {
				$row = $q->fetch_array();
				$q->free();
				$uid = (int) ($row['id'] ?? 0);
			}
		}
		self::$_aiSystemUserId = $uid;
		return $uid;
	}

	/**
	 * @return array{clubs:int,actions:int,bids:int,offers:int,loans:int,accepted:int,rejected:int,sells:int,errors:int}
	 */
	public static function processTick(WebSoccer $websoccer, DbConnection $db) {
		$stats = array(
			'clubs' => 0, 'actions' => 0, 'bids' => 0, 'offers' => 0,
			'loans' => 0, 'accepted' => 0, 'rejected' => 0, 'sells' => 0,
			'rumors' => 0, 'assistant_teams' => 0, 'chains' => 0,
			'transferroom_requests' => 0, 'transferroom_suggestions' => 0,
			'transferroom_expired' => 0, 'transferroom_interested' => 0,
			'transferroom_rejected' => 0, 'errors' => 0,
		);
		if (!AiTransferConfigService::isEnabled()) {
			return $stats;
		}
		if (!getConfig('transfermarket_enabled') && !getConfig('transferoffers_enabled')) {
			return $stats;
		}
		if (!class_exists('AiTransferRoomService')) {
			$trPath = dirname(__FILE__) . '/AiTransferRoomService.class.php';
			if (is_file($trPath)) {
				require_once $trPath;
			}
		}
		AiTransferSchemaService::ensureSchema($db);
		if (class_exists('AiTransferAssistantService')) {
			$as = AiTransferAssistantService::processInactiveUserTeams($websoccer, $db);
			$stats['assistant_teams'] = (int) ($as['teams'] ?? 0);
		}
		if (class_exists('AiTransferYouthNegotiationService')) {
			$yn = AiTransferYouthNegotiationService::processIncomingOffers($websoccer, $db);
			$stats['accepted'] += (int) ($yn['accepted'] ?? 0);
			$stats['rejected'] += (int) ($yn['rejected'] ?? 0);
		}
		if (class_exists('AiTransferNegotiationService')) {
			$negAll = AiTransferNegotiationService::processAllPendingIncomingOffers($websoccer, $db);
			$stats['accepted'] += (int) ($negAll['accepted'] ?? 0);
			$stats['rejected'] += (int) ($negAll['rejected'] ?? 0);
		}
		$clubsPerRun = AiTransferConfigService::clubsPerRun();
		$totalAiClubs = AiTransferClubProfileService::countAiClubIds($db);
		$slots = max(1, (int) ceil(max(1, $totalAiClubs) / max(1, $clubsPerRun)));
		$slot = (int) floor(getNowAsTimestamp() / 1200) % $slots;
		$offsetIndex = $slot * $clubsPerRun;
		if ($offsetIndex >= $totalAiClubs && $totalAiClubs > 0) {
			$offsetIndex = 0;
		}
		$clubIds = AiTransferClubProfileService::listAiClubIds($db, $clubsPerRun, 0, $offsetIndex);
		if (count($clubIds) < $clubsPerRun && $offsetIndex > 0) {
			$wrap = AiTransferClubProfileService::listAiClubIds($db, $clubsPerRun - count($clubIds), 0, 0);
			$seen = array_flip($clubIds);
			foreach ($wrap as $cid) {
				if (!isset($seen[$cid])) {
					$clubIds[] = $cid;
				}
			}
		}
		$maxActions = AiTransferConfigService::maxActionsPerClubPerRun();

		foreach ($clubIds as $clubId) {
			if (!AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$stats['clubs']++;
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
			$actions = 0;
			try {
				if ($actions < $maxActions && class_exists('AiTransferSellService')) {
					$sell = AiTransferSellService::processSellDecisions($websoccer, $db, $clubId, $profile);
					if ((int) ($sell['listed'] ?? 0) > 0) {
						$stats['sells'] += (int) $sell['listed'];
						$stats['actions']++;
						$actions++;
					}
				}
				$analysis = AiTransferSquadAnalysisService::analyzeClub($db, $clubId);
				self::_syncTargetsFromAnalysis($db, $clubId, $analysis);
				$chainNeeds = class_exists('AiTransferChainService')
					? AiTransferChainService::getActiveChainNeeds($db, $clubId)
					: array();
				$stats['chains'] += count($chainNeeds);
				$needs = class_exists('AiTransferChainService')
					? AiTransferChainService::mergePrioritizedNeeds($analysis['needs'], $chainNeeds)
					: $analysis['needs'];
				$highestNeedScore = 0;
				foreach ($needs as $needForPriority) {
					$highestNeedScore = max($highestNeedScore, (int) ($needForPriority['priority_score'] ?? 0));
				}
				$concreteActionAllowed = $highestNeedScore >= AiTransferConfigService::needScoreForAction()
					&& self::_concreteActionAllowed($db, $clubId, $highestNeedScore);
				$now = getNowAsTimestamp();
				$db->queryUpdate(array(
					'last_analysis_ts' => (string) $now,
					'updated_at' => (string) $now,
				), 'ai_club_profiles', 'club_id = %d', $clubId);

				if (class_exists('AiTransferRoomService')) {
					$tr = AiTransferRoomService::processTick($websoccer, $db, $clubId, $profile, $team, $needs);
					$stats['transferroom_requests'] += (int) ($tr['requests'] ?? 0);
					$stats['transferroom_suggestions'] += (int) ($tr['suggestions'] ?? 0);
					$stats['transferroom_expired'] += (int) ($tr['expired'] ?? 0);
					$stats['transferroom_interested'] += (int) ($tr['interested'] ?? 0);
					$stats['transferroom_rejected'] += (int) ($tr['rejected'] ?? 0);
					if ((int) ($tr['requests'] ?? 0) > 0 || (int) ($tr['suggestions'] ?? 0) > 0
						|| (int) ($tr['interested'] ?? 0) > 0 || (int) ($tr['rejected'] ?? 0) > 0) {
						$stats['actions']++;
						$actions++;
					}
				}

				if ($concreteActionAllowed && AiTransferConfigService::competitionBidEnabled() && $actions < $maxActions) {
					if (self::_tryRaiseCompetingListBid($websoccer, $db, $clubId, $profile, $team)) {
						$stats['bids']++;
						$stats['actions']++;
						$actions++;
					}
				}

				foreach ($needs as $need) {
					if ($actions >= $maxActions) {
						break;
					}
					if (!$concreteActionAllowed) {
						break;
					}
					$needScore = (int) ($need['priority_score'] ?? 0);
					if ($needScore > 0 && $needScore < AiTransferConfigService::needScoreForAction()) {
						continue;
					}
					if (getConfig('transferoffers_enabled') && self::_shouldTryDirectOfferBeforeList($clubId, $need, $profile)) {
						$offerRes = self::_tryDirectOfferToUserClub($websoccer, $db, $clubId, $profile, $need, $team);
						if ($offerRes) {
							$stats['offers']++;
							if (!empty($offerRes['loan'])) {
								$stats['loans']++;
							}
							$stats['actions']++;
							$actions++;
							continue;
						}
					}
					$bidRes = self::_tryTransferListBid($websoccer, $db, $clubId, $profile, $need, $team);
					if ($bidRes) {
						$stats['bids']++;
						if (!empty($bidRes['loan'])) {
							$stats['loans']++;
						}
						$stats['actions']++;
						$actions++;
						continue;
					}
					if (getConfig('transferoffers_enabled')) {
						if ($needScore > 0 && $needScore < AiTransferConfigService::needScoreForDirectOffer()) {
							continue;
						}
						$offerRes = self::_tryDirectOfferToUserClub($websoccer, $db, $clubId, $profile, $need, $team);
						if ($offerRes) {
							$stats['offers']++;
							if (!empty($offerRes['loan'])) {
								$stats['loans']++;
							}
							$stats['actions']++;
							$actions++;
						}
					}
				}
				if ($actions > 0) {
					$db->queryUpdate(array(
						'last_action_ts' => (string) getNowAsTimestamp(),
						'updated_at' => (string) getNowAsTimestamp(),
					), 'ai_club_profiles', 'club_id = %d', $clubId);
				}
			} catch (Throwable $e) {
				$stats['errors']++;
				self::_logActivity($db, $clubId, 0, 'error', substr($e->getMessage(), 0, 200), 0);
			}
		}
		if (class_exists('AiTransferRumorService')) {
			$stats['rumors'] = AiTransferRumorService::processTick($websoccer, $db);
		}
		return $stats;
	}

	/**
	 * Führt ausschließlich klassische Einkaufsaktionen aus. Die Kaderanalyse
	 * und Bedarfsspeicherung erfolgen vorher im AiSquadAnalysisJob.
	 */
	public static function processPurchasePhase(WebSoccer $websoccer, DbConnection $db) {
		$stats = array('job' => 'purchase', 'clubs' => 0, 'actions' => 0, 'bids' => 0, 'offers' => 0, 'loans' => 0, 'errors' => 0, 'skipped' => 0);
		if (!AiTransferConfigService::isEnabled()) {
			$stats['skipped'] = 1;
			return $stats;
		}
		$limit = AiTransferConfigService::jobMaxActions('purchase');
		$clubIds = AiTransferClubProfileService::listAiClubIds($db, AiTransferConfigService::jobClubsPerRun('purchase'), 0, 0);
		foreach ($clubIds as $clubId) {
			if ($stats['actions'] >= $limit || !AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$lockKey = 'club:' . (int) $clubId . ':purchase';
			$token = class_exists('AiTransferJobService')
				? AiTransferJobService::acquireLock($db, $lockKey, 'purchase', $clubId, 0, 0, AiTransferConfigService::jobLockSeconds('purchase'))
				: 'legacy';
			if ($token === '') {
				$stats['skipped']++;
				continue;
			}
			try {
				$stats['clubs']++;
				$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
				$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
				$needs = class_exists('AiTransferJobService')
					? AiTransferJobService::activeNeeds($db, $clubId)
					: array();
				if (!count($needs)) {
					self::_logActivity($db, $clubId, 0, 'purchase_skipped', 'Kein gespeicherter aktiver Bedarf', 0);
					if (class_exists('AiTransferJobService') && $token !== 'legacy') {
						AiTransferJobService::releaseLock($db, $lockKey, $token);
					}
					continue;
				}
				$highestNeedScore = 0;
				foreach ($needs as $knownNeed) {
					$highestNeedScore = max($highestNeedScore, (int) ($knownNeed['priority_score'] ?? 0));
				}
				if (!self::_concreteActionAllowed($db, $clubId, $highestNeedScore)) {
					self::_logActivity($db, $clubId, 0, 'purchase_skipped', 'Vereins- oder Markt-Cooldown aktiv', 0);
					if (class_exists('AiTransferJobService') && $token !== 'legacy') {
						AiTransferJobService::releaseLock($db, $lockKey, $token);
					}
					continue;
				}
				if (AiTransferConfigService::competitionBidEnabled()
					&& self::_tryRaiseCompetingListBid($websoccer, $db, $clubId, $profile, $team)) {
					$stats['bids']++;
					$stats['actions']++;
				}
				foreach ($needs as $need) {
					if ($stats['actions'] >= $limit) {
						break;
					}
					$needScore = (int) ($need['priority_score'] ?? 0);
					if ($needScore < AiTransferConfigService::needScoreForAction()) {
						continue;
					}
					if (getConfig('transferoffers_enabled') && self::_shouldTryDirectOfferBeforeList($clubId, $need, $profile)) {
						$result = self::_tryDirectOfferToUserClub($websoccer, $db, $clubId, $profile, $need, $team);
						if ($result) {
							$stats['offers']++;
							$stats['actions']++;
							$stats['loans'] += !empty($result['loan']) ? 1 : 0;
							self::_markNeedNegotiating($db, (int) ($need['id'] ?? 0));
							continue;
						}
					}
					$result = self::_tryTransferListBid($websoccer, $db, $clubId, $profile, $need, $team);
					if ($result) {
						$stats['bids']++;
						$stats['actions']++;
						$stats['loans'] += !empty($result['loan']) ? 1 : 0;
						self::_markNeedNegotiating($db, (int) ($need['id'] ?? 0));
						continue;
					}
					if (!getConfig('transferoffers_enabled') || $needScore < AiTransferConfigService::needScoreForDirectOffer()) {
						continue;
					}
					$result = self::_tryDirectOfferToUserClub($websoccer, $db, $clubId, $profile, $need, $team);
					if ($result) {
						$stats['offers']++;
						$stats['actions']++;
						$stats['loans'] += !empty($result['loan']) ? 1 : 0;
						self::_markNeedNegotiating($db, (int) ($need['id'] ?? 0));
					}
				}
			} catch (Throwable $e) {
				$stats['errors']++;
				self::_logActivity($db, $clubId, 0, 'purchase_error', substr($e->getMessage(), 0, 200), 0);
			}
			if (class_exists('AiTransferJobService') && $token !== 'legacy') {
				AiTransferJobService::releaseLock($db, $lockKey, $token);
			}
		}
		return $stats;
	}

	private static function _markNeedNegotiating(DbConnection $db, $needId) {
		if ($needId < 1) {
			return;
		}
		$db->queryUpdate(array(
			'status' => 'negotiating',
			'updated_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_needs', 'id = %d', $needId);
	}

	/**
	 * @param array{needs:array,squad_count:int} $analysis
	 */
	private static function _syncTargetsFromAnalysis(DbConnection $db, $clubId, array $analysis) {
		$now = getNowAsTimestamp();
		$ttl = AiTransferConfigService::targetTtlSeconds();
		@$db->connection->query(
			"UPDATE `ai_transfer_targets` SET status = 'expired', updated_at = " . (int) $now
			. " WHERE club_id = " . (int) $clubId . " AND status = 'open' AND expires_at > 0 AND expires_at < " . (int) $now
		);
		foreach ($analysis['needs'] as $need) {
			$grp = (string) ($need['group'] ?? '');
			$reason = (string) ($need['reason'] ?? '');
			$prio = (int) ($need['priority'] ?? 3);
			$r = $db->querySelect('id', 'ai_transfer_targets',
				"club_id = %d AND status = 'open' AND position_need = '%s' AND reason = '%s'",
				array((int) $clubId, $grp, $reason), 1);
			$exists = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			if ($exists) {
				continue;
			}
			$db->queryInsert(array(
				'club_id' => (string) (int) $clubId,
				'player_id' => '0',
				'position_need' => $grp,
				'priority' => (string) $prio,
				'transfer_score' => '0',
				'reason' => $reason,
				'status' => 'open',
				'expires_at' => (string) ($now + $ttl),
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
			), 'ai_transfer_targets');
		}
	}

	/**
	 * @param array<string,mixed> $profile
	 * @param array{group:string,priority:int,reason:string} $need
	 */
	private static function _tryTransferListBid(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile, array $need, array $team) {
		if (!getConfig('transfermarket_enabled')) {
			return false;
		}
		if (!$team || (int) ($team['team_budget'] ?? 0) < 10000) {
			return false;
		}
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($need['group']);
		if (!count($positions)) {
			return false;
		}
		$posSql = self::_sqlQuotePositions($positions);
		if ($posSql === '') {
			return false;
		}
		$now = getNowAsTimestamp();
		$lockFilter = self::_resaleLockFilter($db, 'P', $now);
		$managerPriorityBefore = $now - (AiTransferConfigService::managerPriorityDays() * 86400);
		$sql = "SELECT P.id, P.marktwert, P.w_staerke, P.age, P.position_main, P.position_second, P.position_third, P.vertrag_gehalt,"
			. " P.potenzial, P.potenzial_band_min, P.potenzial_band_max, P.development_rate, P.transfermarkt, P.verein_id,"
			. " P.vertrag_spiele, P.vertrag_torpraemie, P.transfer_start, P.transfer_ende, P.transfer_mindestgebot"
			. " , V.liga_id AS seller_league_id, V.strength AS seller_team_strength"
			. " FROM spieler AS P"
			. " INNER JOIN verein AS V ON V.id = P.verein_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE P.status = '1' AND P.transfermarkt = '1' AND P.transfer_ende > " . (int) $now
			. " AND COALESCE(P.lending_owner_id,0)=0"
			. " AND (P.verein_id = 0 OR P.verein_id IS NULL OR P.transfer_start <= " . (int) $managerPriorityBefore . ")"
			. $lockFilter
			. " AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. ' AND (P.position_main IN (' . $posSql . ') OR P.position_second IN (' . $posSql . ')'
			. ' OR P.position_third IN (' . $posSql . '))'
			. " AND P.verein_id != " . (int) $clubId
			. " ORDER BY P.w_staerke DESC LIMIT 40";
		$q = @$db->connection->query($sql);
		if (!$q) {
			return false;
		}
		$candidates = array();
		while ($row = $q->fetch_array()) {
			$pid = (int) ($row['id'] ?? 0);
			if ($pid < 1) {
				continue;
			}
			if (class_exists('PlayerAuctionDataService') && PlayerAuctionDataService::isEnabled()) {
				$auction = PlayerAuctionDataService::getActiveAuctionForPlayer($websoccer, $db, $pid);
				if ($auction && (int) ($auction['id'] ?? 0) > 0) {
					continue;
				}
			}
			$row['strength'] = (int) ($row['w_staerke'] ?? 0);
			if (!empty($need['chain']) && isset($need['min_strength']) && $row['strength'] < (int) $need['min_strength'] - 5) {
				continue;
			}
			if (!self::_isRealisticDestination($team, $row)) {
				continue;
			}
			$row['marketvalue'] = (int) ($row['marktwert'] ?? 0);
			$row['transfer_score'] = AiTransferScoringService::computeTransferScore($row, $profile, $need);
			$candidates[] = $row;
		}
		$q->free();
		if (!count($candidates)) {
			return false;
		}
		usort($candidates, function ($a, $b) {
			return (int) ($b['transfer_score'] ?? 0) - (int) ($a['transfer_score'] ?? 0);
		});
		$player = $candidates[0];
		$playerId = (int) $player['id'];
		$res = self::_placeTransferListBid($websoccer, $db, $clubId, $player, $team, $profile, $need);
		return $res ? $res : false;
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $team
	 * @param array<string,mixed> $profile
	 */
	/**
	 * @return array{ok:bool,loan:bool}|false
	 */
	private static function _placeTransferListBid(WebSoccer $websoccer, DbConnection $db, $clubId, array $player, array $team, array $profile, array $need = array()) {
		$playerId = (int) $player['id'];
		$mv = max(0, (int) ($player['marketvalue'] ?? $player['marktwert'] ?? 0));
		if (self::_recentActivityCount($db, $clubId, $playerId, 'transfer_list_bid', 86400 * 14) >= AiTransferConfigService::listBidMaxRoundsPerPlayer()) {
			return false;
		}
		$pct = AiTransferClubProfileService::adjustBidPct($profile, AiTransferConfigService::bidStartPct());
		if (!empty($need['chain']) && class_exists('AiTransferChainService')) {
			$pct = min(AiTransferConfigService::bidMaxPct(), $pct + AiTransferChainService::bidBoostPctForNeed($need));
		}
		if ((string) ($profile['personality'] ?? '') !== 'panic_buyer'
				&& (string) ($profile['risk_level'] ?? '') === 'aggressive') {
			$pct = min(AiTransferConfigService::bidMaxPct(), $pct + AiTransferConfigService::bidStepPct());
		}
		$valuation = self::_valuation($db, $player, $clubId, $profile, $need, true,
			self::_getOpenListBidderCountForPlayer($db, $playerId) + 1);
		$amount = max((int) round($valuation['expected_low'] * ($pct / 100)), (int) $valuation['expected_low']);
		$highestAmount = self::_getHighestListBidAmount($db, $playerId);
		$minBid = max((int) ($player['transfer_mindestgebot'] ?? 0) - 1, $highestAmount);
		if ($amount <= $minBid) {
			$amount = $minBid + self::_bidStepAmount($mv, $profile);
		}
		$maxBid = (int) $valuation['pain_limit'];
		if ($amount > $maxBid) {
			return false;
		}
		if ($amount >= (int) ($team['team_budget'] ?? 0)) {
			return false;
		}
		if (self::_countOpenTargetsForPlayer($db, $playerId) >= 3) {
			return false;
		}
		if (self::_getOpenListBidderCountForPlayer($db, $playerId) >= AiTransferConfigService::maxParallelListBiddersPerPlayer()) {
			return false;
		}
		$salary = max((int) ceil(((int) ($player['vertrag_gehalt'] ?? 0)) * 1.12), 1000);
		$matches = max(2, (int) ($player['vertrag_spiele'] ?? 2));
		if (!class_exists('TransfermarketDataService')) {
			return false;
		}
		$aiBidUserId = self::_resolveAiSystemUserId($db);
		if ($aiBidUserId < 1) {
			return false;
		}
		$columns = array(
			'spieler_id' => (string) $playerId,
			'user_id' => (string) $aiBidUserId,
			'datum' => (string) getNowAsTimestamp(),
			'abloese' => (string) (int) $amount,
			'handgeld' => '0',
			'vertrag_spiele' => (string) $matches,
			'vertrag_gehalt' => (string) $salary,
			'vertrag_torpraemie' => (string) max(0, (int) ($player['vertrag_torpraemie'] ?? 0)),
			'verein_id' => (string) (int) $clubId,
			'ishighest' => '1',
		);
		if (class_exists('AiTransferOfferBuilderService')) {
			$columns = array_merge($columns, AiTransferOfferBuilderService::buildListBidColumns(array_merge($player, array(
				'need_score' => (int) ($need['priority_score'] ?? 0),
				'chain' => !empty($need['chain']),
				'transfer_type' => self::_transferTypeForNeed($need, $profile, $player, $team),
			)), $profile, (int) $amount));
		} else {
			$columns['installment_seasons'] = '1';
			$columns['loan_enabled'] = '0';
		}
		self::_clearHighestFlagsForPlayer($db, $playerId);
		$db->queryInsert($columns, 'transfer_angebot');
		AiTransferValuationService::log($db, $valuation, $player, array('buyer_club_id' => $clubId,
			'seller_club_id' => (int) ($player['verein_id'] ?? 0), 'need_score' => (int) ($need['priority_score'] ?? 0),
			'transfer_list' => true, 'demand_count' => (int) $valuation['demand_count']), 'transfer_list_bid');
		$isLoan = ((string) ($columns['loan_enabled'] ?? '0') === '1');
		self::_logActivity($db, $clubId, $playerId, $isLoan ? 'transfer_list_loan' : 'transfer_list_bid',
			'pct=' . $pct . ';need=' . (string) ($need['need_type'] ?? '')
			. ';reason=' . (string) ($need['reason'] ?? '')
			. ';Marktwert=' . (int)$valuation['market_value'] . ';KI-Korridor=' . (int)$valuation['expected_low'] . '-' . (int)$valuation['expected_high']
			. ';maximale_Zahlungsbereitschaft=' . (int)$valuation['pain_limit'], (int) $amount);
		if (class_exists('AiTransferRumorService')) {
			AiTransferRumorService::maybePublishForAction($websoccer, $db, $clubId, $playerId, $isLoan ? 'transfer_list_loan' : 'transfer_list_bid', (int) $amount);
		}
		return array('ok' => true, 'loan' => $isLoan, 'player_id' => $playerId);
	}

	/**
	 * @param array<string,mixed> $profile
	 * @param array{group:string} $need
	 */
	private static function _tryDirectOfferToUserClub(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile, array $need, array $team) {
		if (!class_exists('DirectTransfersDataService')) {
			return false;
		}
		$dayStart = strtotime('today', getNowAsTimestamp());
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `ai_transfer_activity`"
			. " WHERE club_id = " . (int) $clubId . " AND action = 'direct_offer'"
			. " AND created_at >= " . (int) $dayStart
		);
		$cnt = 0;
		if ($q) {
			$row = $q->fetch_array();
			$cnt = (int) ($row['c'] ?? 0);
			$q->free();
		}
		if ($cnt >= AiTransferConfigService::maxDirectOffersPerClubPerDay()) {
			return false;
		}
		$needScore = (int) ($need['priority_score'] ?? 0);
		if ($needScore > 0 && $needScore < AiTransferConfigService::needScoreForDirectOffer()) {
			return false;
		}
		if (!$team || (int) ($team['team_budget'] ?? 0) < 50000) {
			return false;
		}
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($need['group']);
		$posIn = self::_sqlQuotePositions($positions);
		if ($posIn === '') {
			return false;
		}
		$now = getNowAsTimestamp();
		$lockFilter = self::_resaleLockFilter($db, 'P', $now);
		$sql = "SELECT P.id, P.marktwert, P.w_staerke, P.age, P.position_main, P.position_second, P.position_third, P.verein_id,"
			. " P.potenzial, P.potenzial_band_min, P.potenzial_band_max, P.development_rate, P.transfermarkt,"
			. " P.vertrag_spiele, P.vertrag_gehalt, P.vertrag_torpraemie,"
			. " V.user_id AS seller_user_id, V.liga_id AS seller_league_id, V.strength AS seller_team_strength"
			. " FROM spieler AS P"
			. " INNER JOIN verein AS V ON V.id = P.verein_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE P.status = '1' AND P.transfermarkt != '1' AND P.unsellable != '1'"
			. " AND COALESCE(P.lending_owner_id,0)=0"
			. $lockFilter
			. " AND P.verein_id > 0 AND P.verein_id != " . (int) $clubId
			. " AND V.status = '1' AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. ' AND (P.position_main IN (' . $posIn . ') OR P.position_second IN (' . $posIn . ')'
			. ' OR P.position_third IN (' . $posIn . '))'
			. " ORDER BY P.w_staerke DESC LIMIT 25";
		$q = @$db->connection->query($sql);
		if (!$q) {
			return false;
		}
		$pick = null;
		while ($row = $q->fetch_array()) {
			$pid = (int) ($row['id'] ?? 0);
			if ($pid < 1) {
				continue;
			}
			if (class_exists('PlayerAuctionDataService') && PlayerAuctionDataService::isEnabled()) {
				$auction = PlayerAuctionDataService::getActiveAuctionForPlayer($websoccer, $db, $pid);
				if ($auction && (int) ($auction['id'] ?? 0) > 0) {
					continue;
				}
			}
			$open = $db->querySelect('id', 'transfer_offer',
				'sender_club_id = %d AND player_id = %d AND rejected_date = 0',
				array((int) $clubId, $pid), 1);
			$has = $open ? $open->fetch_array() : null;
			if ($open) {
				$open->free();
			}
			if ($has) {
				continue;
			}
			$sellerClubId = (int) ($row['verein_id'] ?? 0);
			if (self::_isDirectOfferBlockedByRejections($db, $clubId, $sellerClubId, $pid)) {
				continue;
			}
			if (self::_recentUserClubContacts($db, $clubId, $sellerClubId) >= AiTransferConfigService::directOfferMaxUserClubContactsPerDay()) {
				continue;
			}
			if (self::_getOpenDirectOfferCountForPlayer($db, $pid) >= AiTransferConfigService::maxParallelDirectOffersPerPlayer()) {
				continue;
			}
			if (!self::_isRealisticDestination($team, $row)) {
				continue;
			}
			$row['transfer_score'] = AiTransferScoringService::computeTransferScore($row, $profile, $need);
			if ((int) $row['transfer_score'] < AiTransferConfigService::directOfferMinScore()) {
				continue;
			}
			$isAiSeller = AiTransferClubGuard::isAiControlledClub($db, $sellerClubId, $websoccer);
			if (!$isAiSeller && self::_isLikelyUntouchableForUserClub($row) && (int) $row['transfer_score'] < 88) {
				continue;
			}
			$pick = $row;
			break;
		}
		$q->free();
		if (!$pick) {
			return false;
		}
		$playerId = (int) $pick['id'];
		$sellerClubId = (int) $pick['verein_id'];
		$sellerUserId = (int) $pick['seller_user_id'];
		$isAiSeller = AiTransferClubGuard::isAiControlledClub($db, $sellerClubId, $websoccer);
		if (!$isAiSeller && ($sellerUserId < 1 || !AiTransferClubGuard::isUserManagedClub($db, $sellerClubId, $websoccer))) {
			return false;
		}
		$mv = max(0, (int) ($pick['marktwert'] ?? 0));
		$directPct = self::_directOfferStartPct($pick, $profile, $need);
		if (!empty($need['chain']) && class_exists('AiTransferChainService')) {
			$directPct = min(200, $directPct + AiTransferChainService::bidBoostPctForNeed($need));
		}
		$valuation = self::_valuation($db, $pick, $clubId, $profile, $need, false,
			self::_getOpenDirectOfferCountForPlayer($db, $playerId) + 1);
		$amount = (int) round($valuation['expected_mid'] * max(.82, min(1.08, $directPct / 100)));
		$painLimit = (int) $valuation['pain_limit'];
		if ($amount > $painLimit) {
			return false;
		}
		if ($amount >= (int) ($team['team_budget'] ?? 0)) {
			return false;
		}
		$advanced = class_exists('AiTransferOfferBuilderService')
			? AiTransferOfferBuilderService::buildDirectOfferAdvancedData($db, $clubId, $profile, array_merge($pick, array(
				'need_score' => (int) ($need['priority_score'] ?? 0),
				'chain' => !empty($need['chain']),
				'transfer_type' => self::_transferTypeForNeed($need, $profile, $pick, $team),
			)), $amount, $team)
			: array('contract_matches' => (int) getConfig('transferoffers_contract_matches', 3));
		$exIds = isset($advanced['exchange_out_ids']) && is_array($advanced['exchange_out_ids']) ? $advanced['exchange_out_ids'] : array();
		$ex1 = isset($exIds[0]) ? (int) $exIds[0] : null;
		unset($advanced['exchange_out_ids']);
		$msg = '[KI] ';
		if (!empty($advanced['loan_enabled']) && (string) $advanced['loan_enabled'] === '1') {
			$msg .= 'Leihangebot — ';
		}
		if ($ex1 > 0) {
			$msg .= 'inkl. Tausch — ';
		}
		$msg .= (string) ($pick['position_main'] ?? 'Verstärkung');
		$aiSenderUserId = self::_resolveAiSystemUserId($db);
		if ($aiSenderUserId < 1) {
			return false;
		}
		$offerId = (int) DirectTransfersDataService::createTransferOffer(
			$websoccer,
			$db,
			$playerId,
			$aiSenderUserId,
			(int) $clubId,
			$sellerUserId,
			$sellerClubId,
			$amount,
			$msg,
			$ex1,
			null,
			$advanced
		);
		AiTransferValuationService::log($db, $valuation, $pick, array('buyer_club_id' => $clubId,
			'seller_club_id' => $sellerClubId, 'need_score' => (int) ($need['priority_score'] ?? 0),
			'transfer_list' => false, 'demand_count' => (int) $valuation['demand_count']), 'direct_offer');
		$isLoan = !empty($advanced['loan_enabled']) && (string) $advanced['loan_enabled'] === '1';
		self::_logActivity($db, $clubId, $playerId, $isLoan ? 'direct_loan_offer' : 'direct_offer',
			($isAiSeller ? 'to_ai=' : 'to_user=') . $sellerClubId . ';need=' . (string) ($need['need_type'] ?? '')
			. ';reason=' . (string) ($need['reason'] ?? '')
			. ';Marktwert=' . (int)$valuation['market_value'] . ';KI-Korridor=' . (int)$valuation['expected_low'] . '-' . (int)$valuation['expected_high']
			. ';maximale_Zahlungsbereitschaft=' . (int)$valuation['pain_limit'], $amount);
		if (class_exists('AiTransferRumorService')) {
			AiTransferRumorService::maybePublishForAction($websoccer, $db, $clubId, $playerId, $isLoan ? 'direct_loan_offer' : 'direct_offer', $amount);
		}
		if ($isAiSeller && $offerId > 0 && class_exists('AiTransferNegotiationService')) {
			AiTransferNegotiationService::settleAiBuyerOffer($websoccer, $db, $offerId);
		}
		return array('ok' => true, 'loan' => $isLoan, 'player_id' => $playerId);
	}

	private static function _shouldTryDirectOfferBeforeList($clubId, array $need, array $profile) {
		$needScore = (int) ($need['priority_score'] ?? 0);
		if ($needScore < AiTransferConfigService::needScoreForDirectOffer()) {
			return false;
		}
		$preference = AiTransferConfigService::directOfferPreferencePct();
		if ((string) ($profile['personality'] ?? '') === 'panic_buyer') {
			$preference += 20;
		} elseif ((string) ($profile['personality'] ?? '') === 'frugal') {
			$preference -= 15;
		}
		if ($needScore >= 85) {
			$preference += 15;
		}
		$preference = max(0, min(100, $preference));
		if ($preference <= 0) {
			return false;
		}
		$seed = (string) (int) $clubId . '|' . (string) ($need['id'] ?? '') . '|' . (string) ($need['group'] ?? '') . '|' . date('Ymd', getNowAsTimestamp());
		return ((int) (sprintf('%u', crc32($seed)) % 100) < $preference);
	}

	/**
	 * @param array<int,string> $positions
	 */
	private static function _directOfferStartPct(array $player, array $profile, array $need) {
		$pct = AiTransferClubProfileService::adjustBidPct($profile, AiTransferConfigService::directOfferStartPct());
		$needScore = (int) ($need['priority_score'] ?? 0);
		if ($needScore >= 85) {
			$pct += 8;
		} elseif ($needScore >= 70) {
			$pct += 4;
		}
		if ((string) ($profile['personality'] ?? '') === 'panic_buyer') {
			$pct += ($needScore >= 85) ? 10 : -8;
		}
		if ((string) ($profile['personality'] ?? '') === 'frugal') {
			$pct -= 6;
		}
		if ((string) ($profile['personality'] ?? '') === 'star_hunter' && (int) ($player['w_staerke'] ?? 0) >= AiTransferConfigService::protectedStarStrength()) {
			$pct += 8;
		}
		$age = (int) ($player['age'] ?? 25);
		$strength = (int) ($player['w_staerke'] ?? 0);
		if ($age <= 23 && $strength >= 65) {
			$pct += 5;
		}
		if ($age >= 31) {
			$pct -= 6;
		}
		if ((int) ($player['vertrag_spiele'] ?? 3) <= 1) {
			$pct -= 4;
		}
		return max(60, min(125, $pct));
	}

	private static function _painLimitAmount($marketValue, array $player, array $profile, array $need = array()) {
		// Legacy-Fallback fuer Aufrufer ohne DB-Kontext; neue Gebote nutzen _valuation().
		return AiTransferScoringService::marketValueBidAmount($marketValue, AiTransferConfigService::bidMaxPct());
	}

	private static function _valuation(DbConnection $db, array $player, $clubId, array $profile, array $need, $listed, $demand) {
		if (!class_exists('AiTransferValuationService')) require_once dirname(__FILE__) . '/AiTransferValuationService.class.php';
		return AiTransferValuationService::valuate($db, $player, array(
			'buyer_club_id' => (int) $clubId, 'seller_club_id' => (int) ($player['verein_id'] ?? 0),
			'transfer_list' => (bool) $listed, 'demand_count' => max(1, (int) $demand),
			'need_score' => (int) ($need['priority_score'] ?? 0), 'risk_level' => (string) ($profile['risk_level'] ?? 'balanced'),
			'philosophy' => (string) ($profile['philosophy'] ?? 'balanced'), 'personality' => (string) ($profile['personality'] ?? 'default')
		));
	}

	private static function _bidStepAmount($marketValue, array $profile) {
		$mv = max(1000, (int) $marketValue);
		$risk = (string) ($profile['risk_level'] ?? 'balanced');
		if ($risk === 'cautious') {
			$pct = 3;
		} elseif ($risk === 'aggressive') {
			$pct = 11;
		} else {
			$pct = 7;
		}
		return max(1000, (int) round($mv * ($pct / 100)));
	}

	private static function _transferTypeForNeed(array $need, array $profile, array $player, array $team) {
		$preferred = (string) ($need['preferred_transfer_type'] ?? 'buy');
		if (in_array($preferred, array('loan', 'loan_with_option'), true)) {
			return $preferred;
		}
		if ($preferred === 'buy') {
			return 'buy';
		}
		$age = (int) ($player['age'] ?? 25);
		$marketValue = (int) ($player['marktwert'] ?? $player['marketvalue'] ?? 0);
		$budget = (int) ($team['team_budget'] ?? $team['budget'] ?? 0);
		$needType = (string) ($need['need_type'] ?? '');
		$shortTerm = in_array($needType, array('injury_cover', 'rotation_depth', 'emergency_depth'), true);
		$budgetLimited = ((string) ($profile['philosophy'] ?? '') === 'budget')
			|| ($budget > 0 && $marketValue > 0 && $budget < (int) round($marketValue * 1.2));
		if ($shortTerm || $budgetLimited || $age <= 21) {
			return 'loan_with_option';
		}
		return 'buy';
	}

	private static function _isDirectOfferBlockedByRejections(DbConnection $db, $aiClubId, $userClubId, $playerId) {
		$window = 86400 * 120;
		$playerRejects = self::_recentActivityCount($db, $aiClubId, $playerId, 'direct_user_reject', $window);
		if ($playerRejects >= AiTransferConfigService::directOfferBlockAfterRejects()) {
			return true;
		}
		$factor = max(1, AiTransferConfigService::directOfferRejectEscalationFactor());
		$playerCooldown = AiTransferConfigService::directOfferPlayerRejectCooldownHours() * pow($factor, max(0, $playerRejects - 1));
		if ($playerRejects > 0 && self::_hasRecentActivity($db, $aiClubId, $playerId, 'direct_user_reject', (int) $playerCooldown, 'userclub=' . (int) $userClubId)) {
			return true;
		}
		$clubRejects = self::_recentActivityCountForDetail($db, $aiClubId, 'direct_user_reject', 'userclub=' . (int) $userClubId, $window);
		$clubCooldown = AiTransferConfigService::directOfferClubRejectCooldownHours() * pow($factor, max(0, $clubRejects - 1));
		return ($clubRejects > 0 && self::_hasRecentActivity($db, $aiClubId, 0, 'direct_user_reject', (int) $clubCooldown, 'userclub=' . (int) $userClubId));
	}

	private static function _recentUserClubContacts(DbConnection $db, $aiClubId, $userClubId) {
		$dayStart = strtotime('today', getNowAsTimestamp());
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `ai_transfer_activity` WHERE club_id = " . (int) $aiClubId
			. " AND action IN ('direct_offer','direct_loan_offer') AND detail LIKE '%to_user=" . (int) $userClubId . "%'"
			. " AND created_at >= " . (int) $dayStart
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _isLikelyUntouchableForUserClub(array $player) {
		$strength = (int) ($player['w_staerke'] ?? 0);
		$mv = (int) ($player['marktwert'] ?? 0);
		$age = (int) ($player['age'] ?? 25);
		if ($strength >= AiTransferConfigService::protectedStarStrength() || $mv >= 12000000) {
			return true;
		}
		return ($age <= AiTransferConfigService::protectedTalentAge() && $strength >= 70);
	}

	private static function _hasRecentActivity(DbConnection $db, $clubId, $playerId, $action, $cooldownHours, $detailLike = '') {
		$since = getNowAsTimestamp() - max(1, (int) $cooldownHours) * 3600;
		$sql = "SELECT id FROM `ai_transfer_activity` WHERE club_id = " . (int) $clubId
			. " AND action = '" . $db->connection->real_escape_string((string) $action) . "'"
			. " AND created_at >= " . (int) $since;
		if ((int) $playerId > 0) {
			$sql .= " AND player_id = " . (int) $playerId;
		}
		if ($detailLike !== '') {
			$sql .= " AND detail LIKE '%" . $db->connection->real_escape_string((string) $detailLike) . "%'";
		}
		$sql .= " LIMIT 1";
		$q = @$db->connection->query($sql);
		if (!$q) {
			return false;
		}
		$has = $q->num_rows > 0;
		$q->free();
		return $has;
	}

	private static function _recentActivityCount(DbConnection $db, $clubId, $playerId, $action, $seconds) {
		$sql = "SELECT COUNT(*) AS c FROM `ai_transfer_activity` WHERE club_id = " . (int) $clubId
			. " AND action = '" . $db->connection->real_escape_string((string) $action) . "'"
			. " AND created_at >= " . (int) (getNowAsTimestamp() - max(1, (int) $seconds));
		if ((int) $playerId > 0) {
			$sql .= " AND player_id = " . (int) $playerId;
		}
		$q = @$db->connection->query($sql);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _recentActivityCountForDetail(DbConnection $db, $clubId, $action, $detailLike, $seconds) {
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `ai_transfer_activity` WHERE club_id = " . (int) $clubId
			. " AND action = '" . $db->connection->real_escape_string((string) $action) . "'"
			. " AND detail LIKE '%" . $db->connection->real_escape_string((string) $detailLike) . "%'"
			. " AND created_at >= " . (int) (getNowAsTimestamp() - max(1, (int) $seconds))
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _getHighestListBidAmount(DbConnection $db, $playerId) {
		$q = @$db->connection->query(
			'SELECT MAX(abloese) AS m FROM `transfer_angebot` WHERE spieler_id = ' . (int) $playerId
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['m'] ?? 0);
	}

	private static function _clearHighestFlagsForPlayer(DbConnection $db, $playerId) {
		@$db->connection->query(
			'UPDATE `transfer_angebot` SET ishighest = \'0\' WHERE spieler_id = ' . (int) $playerId
		);
	}

	/**
	 * @param array<int,string> $positions
	 */
	private static function _sqlQuotePositions(array $positions) {
		$out = array();
		foreach ($positions as $p) {
			$p = strtoupper(preg_replace('/[^A-Z]/', '', (string) $p));
			if (strlen($p) >= 1 && strlen($p) <= 4) {
				$out[] = "'" . $p . "'";
			}
		}
		return count($out) ? implode(',', $out) : '';
	}

	/**
	 * Bietergefecht: offenes Ziel mit höherem Fremdgebot → nachbieten.
	 */
	private static function _tryRaiseCompetingListBid(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile, array $team) {
		if (!getConfig('transfermarket_enabled') || !$team) {
			return false;
		}
		$q = @$db->connection->query(
			'SELECT T.player_id, P.marktwert, P.transfer_mindestgebot, P.transfer_start, P.transfer_ende, P.vertrag_gehalt, P.vertrag_spiele, P.vertrag_torpraemie, P.age, P.position_main'
			. ' FROM `ai_transfer_targets` AS T'
			. ' INNER JOIN spieler AS P ON P.id = T.player_id AND P.transfermarkt = \'1\''
			. ' WHERE T.club_id = ' . (int) $clubId . " AND T.status = 'open' AND T.player_id > 0"
			. ' ORDER BY T.priority ASC LIMIT 3'
		);
		if (!$q) {
			return false;
		}
		while ($row = $q->fetch_array()) {
			$pid = (int) ($row['player_id'] ?? 0);
			$highest = self::_getHighestListBidAmount($db, $pid);
			$myBid = self::_getMyListBidAmount($db, $clubId, $pid);
			if ($myBid >= $highest && $highest > 0) {
				continue;
			}
			if ($highest < 1) {
				continue;
			}
			$row['marketvalue'] = (int) ($row['marktwert'] ?? 0);
			$chainNeed = class_exists('AiTransferChainService')
				? array('chain' => true, 'group' => AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_main'] ?? '')))
				: array();
			$res = self::_placeTransferListBid($websoccer, $db, $clubId, $row, $team, $profile, $chainNeed);
			if ($res) {
				$q->free();
				return true;
			}
		}
		$q->free();
		return false;
	}

	private static function _getMyListBidAmount(DbConnection $db, $clubId, $playerId) {
		$q = @$db->connection->query(
			'SELECT MAX(abloese) AS m FROM `transfer_angebot` WHERE spieler_id = ' . (int) $playerId
			. ' AND verein_id = ' . (int) $clubId
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['m'] ?? 0);
	}

	private static function _countOpenTargetsForPlayer(DbConnection $db, $playerId) {
		$q = @$db->connection->query(
			"SELECT COUNT(DISTINCT club_id) AS c FROM `ai_transfer_targets` WHERE player_id = " . (int) $playerId . " AND status = 'open'"
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _getOpenListBidderCountForPlayer(DbConnection $db, $playerId) {
		$q = @$db->connection->query(
			'SELECT COUNT(DISTINCT verein_id) AS c FROM `transfer_angebot` WHERE spieler_id = ' . (int) $playerId
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _getOpenDirectOfferCountForPlayer(DbConnection $db, $playerId) {
		$q = @$db->connection->query(
			'SELECT COUNT(*) AS c FROM `transfer_offer` WHERE player_id = ' . (int) $playerId . ' AND rejected_date = 0'
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	/**
	 * Avoid unrealistic moves: top players should rarely move to much weaker clubs/leagues.
	 *
	 * @param array<string,mixed> $buyerTeam
	 * @param array<string,mixed> $candidate
	 */
	private static function _isRealisticDestination(array $buyerTeam, array $candidate) {
		$playerStrength = (int) ($candidate['w_staerke'] ?? $candidate['strength'] ?? 0);
		if ($playerStrength < 74) {
			return true;
		}
		$buyerStrength = (int) ($buyerTeam['team_strength'] ?? $buyerTeam['strength'] ?? 0);
		$sellerStrength = (int) ($candidate['seller_team_strength'] ?? 0);
		$buyerLeague = (int) ($buyerTeam['team_league_id'] ?? $buyerTeam['liga_id'] ?? 0);
		$sellerLeague = (int) ($candidate['seller_league_id'] ?? 0);
		if ($buyerStrength > 0 && $sellerStrength > 0 && ($sellerStrength - $buyerStrength) >= 12) {
			return false;
		}
		if ($buyerLeague > 0 && $sellerLeague > 0 && $buyerLeague > $sellerLeague && ($buyerLeague - $sellerLeague) >= 2 && $playerStrength >= 78) {
			return false;
		}
		return true;
	}

	/**
	 * Spielerwechsel-Sperren enden an natürlichen Saison-Grenzen. Alte
	 * pauschale 90-Tage-Filter werden bewusst nicht zusätzlich angewandt.
	 */
	private static function _resaleLockFilter(DbConnection $db, $alias, $now) {
		if (!class_exists('PlayerTransferLockService')) {
			return '';
		}
		PlayerTransferLockService::ensureSchema($db);
		$alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias);
		return ' AND COALESCE(' . $alias . '.transfer_resale_lock_until,0) <= ' . (int) $now;
	}

	private static function _logActivity(DbConnection $db, $clubId, $playerId, $action, $detail, $amount) {
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'action' => substr((string) $action, 0, 32),
			'detail' => substr((string) $detail, 0, 255),
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_activity');
	}

	private static function _concreteActionAllowed(DbConnection $db, $clubId, $priorityScore) {
		$marketTarget = AiTransferConfigService::aiToAiCompletionTargetToday();
		// An Ruhetagen werden keine neuen KI-Kaufaktionen angestossen. An aktiven
		// Tagen bleibt etwas Verhandlungsspielraum ueber dem Abschlussziel.
		if ($marketTarget < 1) return false;
		$sinceDay = getNowAsTimestamp() - 86400;
		$actions = "'transfer_list_bid','transfer_list_loan','direct_offer','direct_loan_offer','incoming_bid_raise'";
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `ai_transfer_activity` WHERE created_at >= " . (int) $sinceDay
			. " AND action IN (" . $actions . ")"
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		$dailyActionCap = min(AiTransferConfigService::globalConcreteActionsPerDay(), max(2, $marketTarget * 3));
		if ((int) ($row['c'] ?? 0) >= $dailyActionCap) return false;

		$sinceClub = getNowAsTimestamp() - AiTransferConfigService::clubActionCooldownHours($priorityScore) * 3600;
		$q = @$db->connection->query(
			"SELECT id FROM `ai_transfer_activity` WHERE club_id=" . (int) $clubId
			. " AND created_at >= " . (int) $sinceClub . " AND action IN (" . $actions . ") LIMIT 1"
		);
		$blocked = $q && $q->num_rows > 0;
		if ($q) $q->free();
		return !$blocked;
	}
}
